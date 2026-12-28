<?php

declare(strict_types=1);

namespace Libui;

use Libui\Generated\Enum\SortIndicator;
use Libui\Generated\Enum\TableSelectionMode;
use Libui\Generated\Enum\TableValueType;

/**
 * A data-grid widget backed by a {@see TableModel}.
 *
 * Build a model from a {@see TableModelDelegate}, hand it here, then declare the
 * columns (which map onto model columns by index). libui pulls cell data from
 * the model on demand, so the table updates whenever you notify the model.
 */
final class Table extends Control
{
    /** Columns are always user-editable (libui's uiTableModelColumnAlwaysEditable). */
    public const int ALWAYS_EDITABLE = -2;

    /** Columns are never user-editable (libui's uiTableModelColumnNeverEditable). */
    public const int NEVER_EDITABLE = -1;

    /** No per-row background color column. */
    private const int NO_ROW_BACKGROUND = -1;

    /** The uiTableParams struct; retained so libui's Model pointer stays valid. */
    private \FFI\CData $params;

    /** Kept so the model (and its handler/closures) outlive the table. */
    private TableModel $model;

    /** Number of view columns appended to this table. */
    private int $columnCount = 0;

    /**
     * uiTableTextColumnOptionalParams structs retained while libui holds their
     * pointers. Mirrors how {@see $params} is kept alive as a property.
     *
     * @var list<\FFI\CData>
     */
    private array $retainedStructs = [];

    /**
     * @param TableModel $model the data model backing the table
     * @param int|null $rowBackgroundModelColumn a Color model column to use for
     *        per-row background, or null for none. Read once by uiNewTable() and
     *        immutable thereafter — there is no live setter.
     */
    public function __construct(TableModel $model, ?int $rowBackgroundModelColumn = null)
    {
        Ffi::assertInitialized();
        $ffi = Ffi::get();
        $modelHandle = $model->handle();
        $this->model = $model;
        $this->assertOptionalColorColumn($rowBackgroundModelColumn, 'Row background');

        $this->params = $ffi->new('uiTableParams');
        $this->params->Model = $modelHandle;
        $this->params->RowBackgroundColorModelColumn = $rowBackgroundModelColumn ?? self::NO_ROW_BACKGROUND;

        $this->initializeHandle($ffi->uiNewTable(\FFI::addr($this->params)));
        $model->registerTable($this);
    }

    /** Convenience: build the model from a delegate and wrap it in a table. */
    public static function fromDelegate(TableModelDelegate $delegate, ?int $rowBackgroundModelColumn = null): self
    {
        return new self(new TableModel($delegate), $rowBackgroundModelColumn);
    }

    /** Convenience: wrap an existing TableModel in a table. */
    public static function fromModel(TableModel $model, ?int $rowBackgroundModelColumn = null): self
    {
        return new self($model, $rowBackgroundModelColumn);
    }

    /**
     * Build a read-only table from a list of positional rows.
     *
     * @param list<array<string|int>>       $rows    row-major scalar cells
     * @param array<int|string|float|bool>  $headers column titles; if empty, one column
     *        per first-row cell named "Column 1".."Column N". Non-string headers
     *        (e.g. integer/numeric-string keys from {@see fromAssoc()}) are cast to
     *        string so they can be used as column names.
     */
    public static function fromRows(array $rows, array $headers = []): static
    {
        if ($headers === []) {
            $width = $rows === [] ? 0 : \count($rows[0]);
            $headers = $width === 0
                ? []
                : array_map(static fn (int $i) => 'Column ' . ($i + 1), range(0, $width - 1));
        }

        // Normalize headers to strings once: integer or numeric-string column keys
        // (e.g. from fromAssoc()) would otherwise reach appendTextColumn(string $name)
        // as ints and trigger a TypeError.
        $headers = array_values(array_map(static fn (mixed $h): string => (string) $h, $headers));

        $delegate = new ArrayTableModelDelegate(array_map('array_values', $rows), $headers);
        $table = self::fromDelegate($delegate);
        foreach ($headers as $i => $name) {
            $table->appendTextColumn($name, $i);
        }

        return $table;
    }

    /**
     * Build a read-only table from a list of associative rows.
     *
     * Row/column keys may be strings, ints, or numeric strings — non-string
     * column keys are coerced to column names by {@see fromRows()}.
     *
     * @param list<array<array-key, string|int>> $rows
     * @param array<int|string>|null $columns column keys to show, in order;
     *        defaults to array_keys() of the first row. Header = key.
     */
    public static function fromAssoc(array $rows, ?array $columns = null): static
    {
        $columns ??= $rows === [] ? [] : array_keys($rows[0]);
        $columns = array_values($columns);

        $positional = array_map(
            static fn (array $row) => array_map(static fn (int|string $k) => $row[$k] ?? '', $columns),
            $rows,
        );

        return self::fromRows($positional, $columns);
    }

    /** The TableModel backing this table. */
    public function model(): TableModel
    {
        return $this->model;
    }

    /**
     * Append a text column titled $name that reads from model column
     * $modelColumn (which must have type {@see TableValueType::String}).
     */
    public function appendTextColumn(
        string $name,
        int $modelColumn,
        ?int $editableModelColumn = null,
        ?int $colorModelColumn = null,
    ): static {
        $handle = $this->handle();
        self::assertValidText($name, 'Column name');
        $this->assertModelColumn($modelColumn, TableValueType::String, 'Text');
        $this->assertEditableColumn($editableModelColumn, 'Editable');
        $this->assertOptionalColorColumn($colorModelColumn, 'Color');

        Ffi::get()->uiTableAppendTextColumn(
            $handle,
            $name,
            $modelColumn,
            $editableModelColumn ?? self::NEVER_EDITABLE,
            $this->textColumnParams($colorModelColumn),
        );
        $this->columnCount++;
        return $this;
    }

    /** Build and retain uiTableTextColumnOptionalParams when a color column is set. */
    private function textColumnParams(?int $colorModelColumn): ?\FFI\CData
    {
        if ($colorModelColumn === null) {
            return null;
        }

        $struct = Ffi::get()->new('uiTableTextColumnOptionalParams');
        $struct->ColorModelColumn = $colorModelColumn;
        $this->keepStruct($struct); // retain so the pointer stays valid for libui

        return \FFI::addr($struct);
    }

    /** Retain an optional-params struct so libui's pointer to it stays valid. */
    private function keepStruct(\FFI\CData $struct): void
    {
        $this->retainedStructs[] = $struct;
    }

    /**
     * Append a read-only image column titled $name that reads from model column
     * $imageModelColumn. The model should return Image instances or null for this column.
     */
    public function appendImageColumn(string $name, int $imageModelColumn): static
    {
        $handle = $this->handle();
        self::assertValidText($name, 'Column name');
        $this->assertModelColumn($imageModelColumn, TableValueType::Image, 'Image');

        Ffi::get()->uiTableAppendImageColumn(
            $handle,
            $name,
            $imageModelColumn,
        );
        $this->columnCount++;
        return $this;
    }

    /**
     * Append an image+text column titled $name. The image is read from
     * $imageModelColumn (model returns Image) and the text from $textModelColumn
     * (model returns string). Pass $textEditableModelColumn to make the text editable.
     */
    public function appendImageTextColumn(
        string $name,
        int $imageModelColumn,
        int $textModelColumn,
        ?int $textEditableModelColumn = null,
        ?int $colorModelColumn = null,
    ): static {
        $handle = $this->handle();
        self::assertValidText($name, 'Column name');
        $this->assertModelColumn($imageModelColumn, TableValueType::Image, 'Image');
        $this->assertModelColumn($textModelColumn, TableValueType::String, 'Text');
        $this->assertEditableColumn($textEditableModelColumn, 'Text editable');
        $this->assertOptionalColorColumn($colorModelColumn, 'Color');

        Ffi::get()->uiTableAppendImageTextColumn(
            $handle,
            $name,
            $imageModelColumn,
            $textModelColumn,
            $textEditableModelColumn ?? self::NEVER_EDITABLE,
            $this->textColumnParams($colorModelColumn),
        );
        $this->columnCount++;
        return $this;
    }

    /**
     * Append a checkbox column titled $name that reads from model column
     * $modelColumn. The model should return bool values for this column.
     */
    public function appendCheckboxColumn(string $name, int $modelColumn, ?int $editableModelColumn = null): static
    {
        $handle = $this->handle();
        self::assertValidText($name, 'Column name');
        $this->assertModelColumn($modelColumn, TableValueType::Int, 'Checkbox');
        $this->assertEditableColumn($editableModelColumn, 'Editable');

        Ffi::get()->uiTableAppendCheckboxColumn(
            $handle,
            $name,
            $modelColumn,
            $editableModelColumn ?? self::NEVER_EDITABLE,
        );
        $this->columnCount++;
        return $this;
    }

    /**
     * Append a checkbox+text column titled $name. The checkbox is read from
     * $checkboxModelColumn (model returns bool) and the text from $textModelColumn
     * (model returns string). Pass the editable-column args to allow toggling/editing.
     */
    public function appendCheckboxTextColumn(
        string $name,
        int $checkboxModelColumn,
        int $textModelColumn,
        ?int $checkboxEditableModelColumn = null,
        ?int $textEditableModelColumn = null,
        ?int $colorModelColumn = null,
    ): static {
        $handle = $this->handle();
        self::assertValidText($name, 'Column name');
        $this->assertModelColumn($checkboxModelColumn, TableValueType::Int, 'Checkbox');
        $this->assertModelColumn($textModelColumn, TableValueType::String, 'Text');
        $this->assertEditableColumn($checkboxEditableModelColumn, 'Checkbox editable');
        $this->assertEditableColumn($textEditableModelColumn, 'Text editable');
        $this->assertOptionalColorColumn($colorModelColumn, 'Color');

        Ffi::get()->uiTableAppendCheckboxTextColumn(
            $handle,
            $name,
            $checkboxModelColumn,
            $checkboxEditableModelColumn ?? self::NEVER_EDITABLE,
            $textModelColumn,
            $textEditableModelColumn ?? self::NEVER_EDITABLE,
            $this->textColumnParams($colorModelColumn),
        );
        $this->columnCount++;
        return $this;
    }

    /**
     * Append a progress bar column titled $name that reads from model column
     * $modelColumn. The model should return int values (0-100) for this column.
     */
    public function appendProgressBarColumn(string $name, int $modelColumn): static
    {
        $handle = $this->handle();
        self::assertValidText($name, 'Column name');
        $this->assertModelColumn($modelColumn, TableValueType::Int, 'Progress bar');

        Ffi::get()->uiTableAppendProgressBarColumn(
            $handle,
            $name,
            $modelColumn,
        );
        $this->columnCount++;
        return $this;
    }

    /**
     * Append a button column titled $name that reads from model column
     * $modelColumn.
     *
     * libui delivers a button press through the model's
     * SetCellValue(row, $modelColumn, null) — route click handling through the
     * delegate's {@see TableModelDelegate::setCellValue()}. The optional
     * $clickableModelColumn points at a model column gating which rows show an
     * enabled button (default: always clickable).
     */
    public function appendButtonColumn(string $name, int $modelColumn, ?int $clickableModelColumn = null): static
    {
        $handle = $this->handle();
        self::assertValidText($name, 'Column name');
        $this->assertModelColumn($modelColumn, TableValueType::String, 'Button');
        $this->assertEditableColumn($clickableModelColumn, 'Clickable');

        Ffi::get()->uiTableAppendButtonColumn(
            $handle,
            $name,
            $modelColumn,
            $clickableModelColumn ?? self::NEVER_EDITABLE,
        );
        $this->columnCount++;
        return $this;
    }

    /** Whether the column header row is shown. */
    public function headerVisible(): bool
    {
        return Ffi::get()->uiTableHeaderVisible($this->handle()) !== 0;
    }

    /** Show or hide the column header row. */
    public function setHeaderVisible(bool $visible): static
    {
        Ffi::get()->uiTableHeaderSetVisible($this->handle(), (int) $visible);
        return $this;
    }

    /** Get a column's width in pixels. */
    public function columnWidth(int $column): int
    {
        $handle = $this->handle();
        $this->assertViewColumn($column);

        return Ffi::get()->uiTableColumnWidth($handle, $column);
    }

    /** Set a column's width in pixels. */
    public function setColumnWidth(int $column, int $width): static
    {
        $handle = $this->handle();
        $this->assertViewColumn($column);

        Ffi::get()->uiTableColumnSetWidth($handle, $column, $width);
        return $this;
    }

    // ========================================================================
    // SELECTION MANAGEMENT
    // ========================================================================

    /**
     * Get the current selection mode for the table.
     */
    public function selectionMode(): TableSelectionMode
    {
        return TableSelectionMode::from(Ffi::get()->uiTableGetSelectionMode($this->handle()));
    }

    /**
     * Set the selection mode for the table.
     */
    public function setSelectionMode(TableSelectionMode $mode): static
    {
        Ffi::get()->uiTableSetSelectionMode($this->handle(), $mode->value);
        return $this;
    }

    /**
     * Get the currently selected rows.
     *
     * @return list<int> Array of selected row indices
     */
    public function selectedRows(): array
    {
        $ffi = Ffi::get();
        $sel = $ffi->uiTableGetSelection($this->handle());

        $numSelected = $sel->NumRows;
        $rows = [];

        if ($numSelected > 0 && $sel->Rows !== null) {
            for ($i = 0; $i < $numSelected; $i++) {
                $rows[] = $sel->Rows[$i];
            }
        }

        $ffi->uiFreeTableSelection($sel);

        return $rows;
    }

    /**
     * Set the selected rows programmatically.
     *
     * Honors the current selection mode (e.g. a One/ZeroOrOne table keeps only
     * one row). Pass an empty array to clear the selection.
     *
     * @param int[] $rows Array of row indices to select
     */
    public function setSelectedRows(array $rows): static
    {
        $handle = $this->handle();
        $ffi = Ffi::get();
        $sel = $ffi->new('uiTableSelection');

        if ($rows === []) {
            $sel->NumRows = 0;
            $sel->Rows = null;
            $ffi->uiTableSetSelection($handle, \FFI::addr($sel));
            return $this;
        }

        $numRows = $this->model->numRows();
        $validated = [];
        foreach ($rows as $row) {
            /** @phpstan-ignore function.alreadyNarrowedType */
            if (! \is_int($row)) {
                throw new \InvalidArgumentException(
                    \sprintf('Selected row index must be an int, got %s.', \get_debug_type($row)),
                );
            }
            if ($row < 0 || $row >= $numRows) {
                throw new \OutOfBoundsException(
                    \sprintf('Selected row %d is out of bounds for model with %d row(s).', $row, $numRows),
                );
            }
            $validated[] = $row;
        }

        $count = \count($validated);

        // Allocate a C int[] for the row indices and keep it alive for the call.
        $buffer = $ffi->new("int[{$count}]");
        foreach ($validated as $i => $row) {
            $buffer[$i] = $row;
        }

        $sel->NumRows = $count;
        $sel->Rows = $ffi->cast('int *', \FFI::addr($buffer[0]));
        $ffi->uiTableSetSelection($handle, \FFI::addr($sel));

        return $this;
    }

    /**
     * Register a callback for when the table selection changes.
     */
    public function onSelectionChanged(callable $cb): static
    {
        $fn = Control::keep(function ($t) use ($cb) {
            // A throw escaping into libui's C trampoline is a hard fatal — guard it
            // like onRowClicked()/onRowDoubleClicked() do.
            try {
                $cb($this);
            } catch (\Throwable $e) {
                fwrite(STDERR, "[Table::onSelectionChanged] {$e->getMessage()}\n");
            }
        });
        Ffi::get()->uiTableOnSelectionChanged($this->handle(), $fn, null);
        return $this;
    }

    /**
     * Register a callback for when a row is clicked.
     *
     * The callback receives the Table instance and the clicked row index:
     * `fn (Table $t, int $row)`. Old `fn ($t)` callbacks keep working — the
     * extra argument is simply ignored.
     */
    public function onRowClicked(callable $cb): static
    {
        $fn = Control::keep(function ($t, $row) use ($cb) {
            try {
                $cb($this, $row);
            } catch (\Throwable $e) {
                fwrite(STDERR, "[Table::onRowClicked] {$e->getMessage()}\n");
            }
        });
        Ffi::get()->uiTableOnRowClicked($this->handle(), $fn, null);
        return $this;
    }

    /**
     * Register a callback for when a row is double-clicked.
     *
     * The callback receives the Table instance and the clicked row index:
     * `fn (Table $t, int $row)`. Old `fn ($t)` callbacks keep working — the
     * extra argument is simply ignored.
     */
    public function onRowDoubleClicked(callable $cb): static
    {
        $fn = Control::keep(function ($t, $row) use ($cb) {
            try {
                $cb($this, $row);
            } catch (\Throwable $e) {
                fwrite(STDERR, "[Table::onRowDoubleClicked] {$e->getMessage()}\n");
            }
        });
        Ffi::get()->uiTableOnRowDoubleClicked($this->handle(), $fn, null);
        return $this;
    }

    /**
     * Register a callback for when a column header is clicked.
     *
     * The callback receives the Table instance and the clicked column index:
     * `fn (Table $t, int $column)`. Pair it with {@see setSortIndicator()} to
     * implement sortable columns.
     */
    public function onHeaderClicked(callable $cb): static
    {
        $fn = Control::keep(function ($t, $column) use ($cb) {
            try {
                $cb($this, $column);
            } catch (\Throwable $e) {
                fwrite(STDERR, "[Table::onHeaderClicked] {$e->getMessage()}\n");
            }
        });
        Ffi::get()->uiTableHeaderOnClicked($this->handle(), $fn, null);
        return $this;
    }

    /**
     * Set the sort indicator arrow shown on a column's header.
     */
    public function setSortIndicator(int $column, SortIndicator $indicator): static
    {
        $handle = $this->handle();
        $this->assertViewColumn($column);

        Ffi::get()->uiTableHeaderSetSortIndicator($handle, $column, $indicator->value);
        return $this;
    }

    /**
     * Get the sort indicator currently shown on a column's header.
     */
    public function sortIndicator(int $column): SortIndicator
    {
        $handle = $this->handle();
        $this->assertViewColumn($column);

        return SortIndicator::from(Ffi::get()->uiTableHeaderSortIndicator($handle, $column));
    }

    private static function assertValidText(string $value, string $paramName): void
    {
        if (\str_contains($value, "\0")) {
            throw new \InvalidArgumentException("{$paramName} must not contain NUL bytes.");
        }
        if (\preg_match('//u', $value) !== 1) {
            throw new \InvalidArgumentException("{$paramName} must be valid UTF-8.");
        }
    }

    private function assertModelColumn(int $column, TableValueType $expected, string $role): void
    {
        $numColumns = $this->model->numColumns();
        if ($column < 0 || $column >= $numColumns) {
            throw new \OutOfBoundsException(
                \sprintf('%s column %d is out of bounds for model with %d column(s).', $role, $column, $numColumns),
            );
        }

        $actual = $this->model->columnType($column);
        if ($actual !== $expected) {
            throw new \InvalidArgumentException(
                \sprintf(
                    '%s column %d has model type %s, expected %s.',
                    $role,
                    $column,
                    $actual->name,
                    $expected->name,
                ),
            );
        }
    }

    private function assertEditableColumn(?int $column, string $role): void
    {
        if ($column === null || $column === self::ALWAYS_EDITABLE || $column === self::NEVER_EDITABLE) {
            return;
        }

        $this->assertModelColumn($column, TableValueType::Int, $role);
    }

    private function assertOptionalColorColumn(?int $column, string $role): void
    {
        if ($column === null) {
            return;
        }

        $this->assertModelColumn($column, TableValueType::Color, $role);
    }

    private function assertViewColumn(int $column): void
    {
        if ($column < 0 || $column >= $this->columnCount) {
            throw new \OutOfBoundsException(
                \sprintf('Table column %d is out of bounds (table has %d column(s)).', $column, $this->columnCount),
            );
        }
    }
}
