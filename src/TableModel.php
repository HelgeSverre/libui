<?php

declare(strict_types=1);

namespace Libui;

use Libui\Generated\Enum\TableValueType;

/**
 * Bridges a {@see TableModelDelegate} to libui's uiTableModel.
 *
 * libui pulls table data through a uiTableModelHandler — a struct of five C
 * function pointers (NumColumns/ColumnType/NumRows/CellValue/SetCellValue). We
 * build that struct, bind each field to a PHP closure that defers to the
 * delegate, and keep both the struct and the closures alive for the model's
 * lifetime (libui holds raw pointers to them).
 *
 * The closures run inside libui's event loop, so a PHP exception escaping one
 * is a hard fatal ("throwing from FFI callbacks is not allowed"); each is
 * wrapped in guard() and reports to STDERR with a safe fallback instead.
 */
final class TableModel
{
    /** Native ownership cannot be duplicated by PHP object cloning. */
    private function __clone(): void {}

    /** The uiTableModelHandler vtable; retained so libui's pointer stays valid. */
    private \FFI\CData $handler;

    /** The uiTableModel* created from the handler. */
    private \FFI\CData $model;

    /** Whether {@see free()} has already released the model (guards double-free). */
    private bool $freed = false;

    /**
     * Trampolines for the five vtable fields, retained against GC.
     *
     * @var array<string, callable>
     */
    private array $callbacks = [];

    /** @var \WeakMap<Table,null>|null */
    private ?\WeakMap $tables = null;

    /** Keep native model teardown behind the last table using it. @internal */
    public function registerTable(Table $table): void
    {
        $this->tables ??= new \WeakMap();
        $this->tables[$table] = null;
    }

    public static function fromDelegate(TableModelDelegate $delegate): self
    {
        return new self($delegate);
    }

    public function __construct(
        private readonly TableModelDelegate $delegate,
    ) {
        Ffi::assertInitialized();
        $ffi = Ffi::get();
        $this->handler = $this->makeHandler();
        $this->model = $ffi->uiNewTableModel(\FFI::addr($this->handler));
        Lifecycle::registerModel($this);
    }

    /** The raw uiTableModel* — pass this into a {@see Table}. */
    public function handle(): \FFI\CData
    {
        if ($this->freed) {
            throw new \LogicException('The table model has been freed.');
        }
        return $this->model;
    }

    /**
     * Release the underlying uiTableModel.
     *
     * libui's allocation tracker aborts the process inside {@see Ffi::uninit()}
     * if any model is left unfreed (SIGTRAP, exit 133), so every model must be
     * freed exactly once. The ordering is strict — libui also aborts if you
     * free a model while a uiTable is still using it — so:
     *
     *   1. the owning {@see Table} must already be destroyed, and
     *   2. {@see Ffi::uninit()} must come afterwards.
     *
     * In the usual flow the table is destroyed together with its window when
     * the window closes, so free the model once the loop has returned:
     *
     *   Ffi::main();
     *   $table->model()->free();
     *   Ffi::uninit();
     *
     * Idempotent: a second call is a no-op (freeing twice also aborts libui).
     *
     * You no longer have to remember this: every model registers itself with
     * {@see Lifecycle}, and {@see Ffi::uninit()} frees whatever is still live
     * before tearing libui down. Calling free() explicitly remains valid (it
     * frees + de-registers, leaving uninit()'s sweep a no-op).
     */
    public function free(): void
    {
        if ($this->freed) {
            return;
        }
        foreach ($this->tables ?? [] as $table => $_) {
            if (! $table->isDestroyed()) {
                throw new \LogicException('Destroy every table using the model before freeing it.');
            }
        }
        Ffi::get()->uiFreeTableModel($this->model);
        $this->freed = true;
        Lifecycle::unregisterModel($this);
    }

    /** @internal */
    public function numColumns(): int
    {
        return \max(0, $this->delegate->numColumns());
    }

    /** @internal */
    public function numRows(): int
    {
        return \max(0, $this->delegate->numRows());
    }

    /** @internal */
    public function columnType(int $column): TableValueType
    {
        $numColumns = $this->numColumns();
        if ($column < 0 || $column >= $numColumns) {
            throw new \OutOfBoundsException(
                \sprintf('Model column %d is out of bounds for model with %d column(s).', $column, $numColumns),
            );
        }

        return $this->delegate->columnType($column);
    }

    /** Notify libui that a new row appeared at $index so it can refresh. */
    public function rowInserted(int $index): void
    {
        $handle = $this->handle();
        $numRows = $this->numRows();
        if ($index < 0 || $index > $numRows) {
            throw new \OutOfBoundsException(
                \sprintf('Inserted row index %d is out of bounds for model with %d row(s).', $index, $numRows),
            );
        }

        Ffi::get()->uiTableModelRowInserted($handle, $index);
    }

    /** Notify libui that the row at $index changed so it can repaint it. */
    public function rowChanged(int $index): void
    {
        $handle = $this->handle();
        $numRows = $this->numRows();
        if ($index < 0 || $index >= $numRows) {
            throw new \OutOfBoundsException(
                \sprintf('Changed row index %d is out of bounds for model with %d row(s).', $index, $numRows),
            );
        }

        Ffi::get()->uiTableModelRowChanged($handle, $index);
    }

    /** Notify libui that the row at $index was removed. */
    public function rowDeleted(int $index): void
    {
        $handle = $this->handle();
        $numRows = $this->numRows();
        if ($index < 0 || $index > $numRows) {
            throw new \OutOfBoundsException(
                \sprintf('Deleted row index %d is out of bounds for model with %d row(s).', $index, $numRows),
            );
        }

        Ffi::get()->uiTableModelRowDeleted($handle, $index);
    }

    private function makeHandler(): \FFI\CData
    {
        $ffi = Ffi::get();
        $handler = $ffi->new('uiTableModelHandler');
        $delegate = $this->delegate;

        $this->callbacks['NumColumns'] = static fn ($mh, $m): int => \max(0, (int) self::guard($delegate->numColumns(...), 0));
        $this->callbacks['ColumnType'] = static fn ($mh, $m, $column): int => (int) self::guard(
            static fn (): int => $delegate->columnType($column)->value,
            TableValueType::String->value,
        );
        $this->callbacks['NumRows'] = static fn ($mh, $m): int => \max(0, (int) self::guard($delegate->numRows(...), 0));
        // libui takes ownership of the returned uiTableValue* and frees it, so we
        // mint a fresh one per call and hand off the pointer. The image fallback
        // (below) is created on demand and pinned by this closure — itself retained
        // in $this->callbacks — so it outlives the table.
        $fallbackImage = null;
        $this->callbacks['CellValue'] = static function ($mh, $m, $row, $column) use ($delegate, $ffi, &$fallbackImage) {
            /** @var TableValueType $type */
            $type = self::guard(
                static fn (): TableValueType => $delegate->columnType($column),
                TableValueType::String,
            );

            try {
                $value = $delegate->cellValue($row, $column);

                // Only Color is NULL-guarded by libui (null means "no custom color").
                // String, Int, and Image are dereferenced unconditionally by libui, so
                // every non-Color branch must return a valid uiTableValue* even when
                // the delegate returns null, an unconvertible value, or throws.
                return match ($type) {
                    TableValueType::Int => $ffi->uiNewTableValueInt(self::coerceInt($value)),
                    TableValueType::Color => $value instanceof Color
                        ? $ffi->uiNewTableValueColor($value->r, $value->g, $value->b, $value->a)
                        : null,
                    TableValueType::Image => self::imageValue($ffi, $value, $fallbackImage),
                    // String column: bool is cast to "1"/"" by PHP — checkbox columns
                    // are Int, so bool-as-text here is the caller's explicit choice.
                    TableValueType::String => $ffi->uiNewTableValueString(self::coerceString($value)),
                };
            } catch (\Throwable $e) {
                fwrite(STDERR, "[TableModel] handler error: {$e->getMessage()}\n  at {$e->getFile()}:{$e->getLine()}\n");

                return match ($type) {
                    TableValueType::Int => $ffi->uiNewTableValueInt(0),
                    TableValueType::Color => null,
                    TableValueType::Image => self::imageValue($ffi, null, $fallbackImage),
                    TableValueType::String => $ffi->uiNewTableValueString(''),
                };
            }
        };
        $this->callbacks['SetCellValue'] = static function ($mh, $m, $row, $column, $value) use ($delegate, $ffi): void {
            self::guard(
                static function () use ($delegate, $ffi, $row, $column, $value): void {
                    // $value is null when libui clears a cell (e.g. button columns).
                    $marshaled = null;
                    if ($value !== null) {
                        $type = $ffi->uiTableValueGetType($value);
                        if ($type === TableValueType::Int->value) {
                            $marshaled = $ffi->uiTableValueInt($value);
                        } else {
                            // PHP FFI marshals `const char *` directly to string|null, while
                            // non-const/stubbed pointers arrive as ?\FFI\CData.
                            /** @var \FFI\CData|string|null $raw */
                            $raw = $ffi->uiTableValueString($value);
                            $marshaled = $raw instanceof \FFI\CData ? Ffi::borrowedString($raw) : (string) $raw;
                        }
                    }
                    $delegate->setCellValue($row, $column, $marshaled);
                    $delegate->cellValueChanged($row, $column);
                },
                null,
            );
        };

        $handler->NumColumns = $this->callbacks['NumColumns'];
        $handler->ColumnType = $this->callbacks['ColumnType'];
        $handler->NumRows = $this->callbacks['NumRows'];
        $handler->CellValue = $this->callbacks['CellValue'];
        $handler->SetCellValue = $this->callbacks['SetCellValue'];

        return $handler;
    }

    /** Run a delegate callback, returning $fallback rather than throwing into C. */
    private static function guard(callable $fn, mixed $fallback): mixed
    {
        try {
            return $fn();
        } catch (\Throwable $e) {
            fwrite(STDERR, "[TableModel] handler error: {$e->getMessage()}\n  at {$e->getFile()}:{$e->getLine()}\n");
            return $fallback;
        }
    }

    /** Coerce a delegate cell value to string without letting TypeError/Error escape. */
    private static function coerceString(mixed $value): string
    {
        if (\is_scalar($value) || $value instanceof \Stringable) {
            return (string) $value;
        }

        return '';
    }

    /** Coerce a delegate cell value to int without letting TypeError/Warning escape. */
    private static function coerceInt(mixed $value): int
    {
        return match (true) {
            \is_int($value) => $value,
            \is_bool($value) => (int) $value,
            \is_float($value) => \is_finite($value) ? (int) $value : 0,
            \is_string($value) && \is_numeric($value) => (int) $value,
            default => 0,
        };
    }

    /**
     * Marshal an Image-column cell value into a uiTableValue*.
     *
     * libui's image column dereferences the value with no null guard, so
     * returning a C NULL for a missing image would segfault the process. When a
     * cell yields a non-Image or a freed Image we substitute a shared 1x1
     * transparent fallback (lazily created, pinned via $fallback by reference)
     * and warn, turning a hard crash into a blank cell.
     */
    private static function imageValue(\FFI $ffi, mixed $value, ?Image &$fallback): \FFI\CData
    {
        if ($value instanceof Image && ! $value->isFreed()) {
            return $ffi->uiNewTableValueImage($value->handle());
        }

        fwrite(STDERR, "[TableModel] an Image column cell returned a non-Image value; using a blank fallback\n");
        if ($fallback === null || $fallback->isFreed()) {
            $fallback = Image::fromRgba("\x00\x00\x00\x00", 1, 1);
        }

        return $ffi->uiNewTableValueImage($fallback->handle());
    }
}
