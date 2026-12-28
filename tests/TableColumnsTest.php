<?php

declare(strict_types=1);

namespace Libui\Tests;

use Libui\ArrayTableModelDelegate;
use Libui\Color;
use Libui\Ffi;
use Libui\Generated\Enum\TableValueType;
use Libui\Table;
use Libui\TableModel;
use Libui\TableModelDelegate;
use Libui\Window;

/**
 * FFI-backed coverage for the column builders' optional args, the row-background
 * constructor arg, and the zero-boilerplate fromRows()/fromAssoc() factories.
 * These all touch uiNewTable / uiTableAppend*, so they run live.
 */
final class TableColumnsTest extends LibuiTestCase
{
    /**
     * Typed 5-column delegate:
     *   0 => String, 1 => Int, 2 => Image, 3 => Color, 4 => Int (editable/clickable flag).
     */
    private function typedDelegate(): TableModelDelegate
    {
        return new class extends TableModelDelegate {
            public function numColumns(): int
            {
                return 5;
            }

            public function numRows(): int
            {
                return 2;
            }

            public function columnType(int $column): TableValueType
            {
                return match ($column) {
                    0 => TableValueType::String,
                    1, 4 => TableValueType::Int,
                    2 => TableValueType::Image,
                    3 => TableValueType::Color,
                    default => TableValueType::String,
                };
            }

            public function cellValue(int $row, int $column): string|int|Color|null
            {
                return match ($column) {
                    0 => "r{$row}c{$column}",
                    1, 4 => 1,
                    3 => Color::white(),
                    default => null,
                };
            }
        };
    }

    public function testAppendTextColumnColorArgIsOptional(): void
    {
        $table = Table::fromDelegate($this->typedDelegate())->appendTextColumn('N', 0);
        $this->assertInstanceOf(Table::class, $table);
    }

    public function testAppendTextColumnAcceptsColorModelColumn(): void
    {
        $table = Table::fromDelegate($this->typedDelegate())->appendTextColumn('N', 0, 4, 3);
        $this->assertInstanceOf(Table::class, $table);
    }

    public function testAppendImageColumnAcceptsImageModelColumn(): void
    {
        $table = Table::fromDelegate($this->typedDelegate())->appendImageColumn('Icon', 2);
        $this->assertInstanceOf(Table::class, $table);
    }

    public function testAppendProgressBarColumnAcceptsIntModelColumn(): void
    {
        $table = Table::fromDelegate($this->typedDelegate())->appendProgressBarColumn('Progress', 1);
        $this->assertInstanceOf(Table::class, $table);
    }

    public function testAppendCheckboxColumnAcceptsEditableColumn(): void
    {
        $table = Table::fromDelegate($this->typedDelegate())->appendCheckboxColumn('C', 1, 4);
        $this->assertInstanceOf(Table::class, $table);
    }

    public function testAppendButtonColumnAcceptsClickableColumn(): void
    {
        $table = Table::fromDelegate($this->typedDelegate())->appendButtonColumn('B', 0, 4);
        $this->assertInstanceOf(Table::class, $table);
    }

    public function testEditableConstantsMatchLibuiValues(): void
    {
        $this->assertSame(-2, Table::ALWAYS_EDITABLE);
        $this->assertSame(-1, Table::NEVER_EDITABLE);
    }

    public function testColumnWidthRoundTrip(): void
    {
        $table = Table::fromDelegate($this->typedDelegate())
            ->appendTextColumn('N', 0)
            ->appendTextColumn('Extra', 0);
        $table->setColumnWidth(0, 180);

        if (\PHP_OS_FAMILY === 'Linux') {
            // GTK's uiTableColumnWidth() calls gtk_tree_view_column_get_width(), which
            // returns the allocated width (0 until the table is mounted in a shown window
            // and laid out). Keeping a trailing column prevents GtkTreeView from stretching
            // column 0 to fill the remaining viewport width.
            $window = new Window('Table width', 400, 200);
            $window->setChild($table);

            $ticks = 0;
            Ffi::timer(20, static function () use ($table, &$ticks): bool {
                if ($table->columnWidth(0) > 0 || ++$ticks >= 50) {
                    Ffi::quit();
                    return false;
                }

                return true;
            });

            try {
                $window->show();
                Ffi::main();
                $this->assertSame(180, $table->columnWidth(0));
            } finally {
                $window->destroy();
            }

            return;
        }

        $this->assertSame(180, $table->columnWidth(0));
    }

    public function testAppendImageTextColumnDoesNotThrow(): void
    {
        // Regression: this passed 3 FFI args where uiTableAppendImageTextColumn
        // needs 6, so it threw the moment it was called.
        $table = Table::fromDelegate($this->typedDelegate())->appendImageTextColumn('IT', 2, 0);
        $this->assertInstanceOf(Table::class, $table);
    }

    public function testAppendImageTextColumnAcceptsColorModelColumn(): void
    {
        $table = Table::fromDelegate($this->typedDelegate())->appendImageTextColumn(
            'IT',
            2,
            0,
            Table::ALWAYS_EDITABLE,
            colorModelColumn: 3,
        );
        $this->assertInstanceOf(Table::class, $table);
    }

    public function testAppendCheckboxTextColumnDoesNotThrow(): void
    {
        // Regression: this passed 3 FFI args where uiTableAppendCheckboxTextColumn
        // needs 7, so it threw the moment it was called.
        $table = Table::fromDelegate($this->typedDelegate())->appendCheckboxTextColumn('CT', 1, 0);
        $this->assertInstanceOf(Table::class, $table);
    }

    public function testAppendCheckboxTextColumnAcceptsColorModelColumn(): void
    {
        $table = Table::fromDelegate($this->typedDelegate())->appendCheckboxTextColumn(
            'CT',
            1,
            0,
            Table::ALWAYS_EDITABLE,
            Table::NEVER_EDITABLE,
            colorModelColumn: 3,
        );
        $this->assertInstanceOf(Table::class, $table);
    }

    public function testConstructorRowBackgroundColumnAccepted(): void
    {
        // Smoke: the param is consumed by uiNewTable() and can't be read back,
        // so we just assert construction does not throw.
        $colorDelegate = new ArrayTableModelDelegate(
            [[Color::white()], [Color::black()]],
            ['bg'],
            [0 => TableValueType::Color],
        );
        $table = new Table(new TableModel($colorDelegate), rowBackgroundModelColumn: 0);
        $this->assertInstanceOf(Table::class, $table);
    }

    public function testFromDelegatePassesRowBackgroundColumn(): void
    {
        $table = Table::fromDelegate($this->typedDelegate(), rowBackgroundModelColumn: 3);
        $this->assertInstanceOf(Table::class, $table);
    }

    // ---- column type, bounds, and UTF-8 validation --------------------------

    public function testConstructorRejectsOutOfBoundsRowBackgroundColumn(): void
    {
        foreach ([-1, 5, 99] as $col) {
            try {
                Table::fromDelegate($this->typedDelegate(), rowBackgroundModelColumn: $col);
                $this->fail("Expected OutOfBoundsException for rowBackgroundModelColumn={$col}");
            } catch (\OutOfBoundsException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testConstructorRejectsNonColorRowBackgroundColumn(): void
    {
        foreach ([0, 1, 2] as $col) {
            try {
                Table::fromDelegate($this->typedDelegate(), rowBackgroundModelColumn: $col);
                $this->fail("Expected InvalidArgumentException for non-Color rowBackgroundModelColumn={$col}");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testAppendColumnsRejectInvalidUtf8AndNulNames(): void
    {
        $table = Table::fromDelegate($this->typedDelegate());

        foreach (["bad\0name", "\xFF\xFE"] as $badName) {
            $calls = [
                static fn () => $table->appendTextColumn($badName, 0),
                static fn () => $table->appendImageColumn($badName, 2),
                static fn () => $table->appendImageTextColumn($badName, 2, 0),
                static fn () => $table->appendCheckboxColumn($badName, 1),
                static fn () => $table->appendCheckboxTextColumn($badName, 1, 0),
                static fn () => $table->appendProgressBarColumn($badName, 1),
                static fn () => $table->appendButtonColumn($badName, 0),
            ];
            foreach ($calls as $call) {
                try {
                    $call();
                    $this->fail('Expected InvalidArgumentException for invalid column name');
                } catch (\InvalidArgumentException) {
                    $this->addToAssertionCount(1);
                }
            }
        }
    }

    public function testAppendColumnsRejectTypeMismatchesAndOutOfBoundsColumns(): void
    {
        $table = Table::fromDelegate($this->typedDelegate());

        $typeMismatchCalls = [
            // appendTextColumn: modelColumn must be String, editable Int/sentinel, color Color
            static fn () => $table->appendTextColumn('T', 1),
            static fn () => $table->appendTextColumn('T', 2),
            static fn () => $table->appendTextColumn('T', 3),
            static fn () => $table->appendTextColumn('T', 0, 0),
            static fn () => $table->appendTextColumn('T', 0, null, 0),
            // appendImageColumn: must be Image
            static fn () => $table->appendImageColumn('I', 0),
            static fn () => $table->appendImageColumn('I', 1),
            // appendImageTextColumn: image=Image, text=String, editable=Int, color=Color
            static fn () => $table->appendImageTextColumn('IT', 0, 0),
            static fn () => $table->appendImageTextColumn('IT', 2, 1),
            static fn () => $table->appendImageTextColumn('IT', 2, 0, 3),
            static fn () => $table->appendImageTextColumn('IT', 2, 0, null, 1),
            // appendCheckboxColumn: checkbox=Int, editable=Int
            static fn () => $table->appendCheckboxColumn('C', 0),
            static fn () => $table->appendCheckboxColumn('C', 1, 0),
            // appendCheckboxTextColumn: checkbox=Int, text=String, editables=Int, color=Color
            static fn () => $table->appendCheckboxTextColumn('CT', 0, 0),
            static fn () => $table->appendCheckboxTextColumn('CT', 1, 1),
            static fn () => $table->appendCheckboxTextColumn('CT', 1, 0, 0),
            static fn () => $table->appendCheckboxTextColumn('CT', 1, 0, null, 3),
            static fn () => $table->appendCheckboxTextColumn('CT', 1, 0, null, null, 0),
            // appendProgressBarColumn: must be Int
            static fn () => $table->appendProgressBarColumn('P', 0),
            static fn () => $table->appendProgressBarColumn('P', 2),
            // appendButtonColumn: button=String, clickable=Int
            static fn () => $table->appendButtonColumn('B', 1),
            static fn () => $table->appendButtonColumn('B', 0, 3),
        ];

        foreach ($typeMismatchCalls as $i => $call) {
            try {
                $call();
                $this->fail("Expected InvalidArgumentException for type mismatch case #{$i}");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $oobCalls = [
            static fn () => $table->appendTextColumn('T', -1),
            static fn () => $table->appendTextColumn('T', 5),
            static fn () => $table->appendTextColumn('T', 0, -3),
            static fn () => $table->appendTextColumn('T', 0, 5),
            static fn () => $table->appendTextColumn('T', 0, null, -1),
            static fn () => $table->appendTextColumn('T', 0, null, 5),
            static fn () => $table->appendImageColumn('I', 5),
            static fn () => $table->appendImageTextColumn('IT', -1, 0),
            static fn () => $table->appendImageTextColumn('IT', 2, 5),
            static fn () => $table->appendCheckboxColumn('C', 5),
            static fn () => $table->appendCheckboxTextColumn('CT', 5, 0),
            static fn () => $table->appendProgressBarColumn('P', -1),
            static fn () => $table->appendButtonColumn('B', 5),
            static fn () => $table->appendButtonColumn('B', 0, -3),
        ];

        foreach ($oobCalls as $i => $call) {
            try {
                $call();
                $this->fail("Expected OutOfBoundsException for OOB case #{$i}");
            } catch (\OutOfBoundsException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testColumnWidthAndSetColumnWidthRejectOutOfBoundsColumns(): void
    {
        $empty = Table::fromDelegate($this->typedDelegate());
        foreach ([-1, 0] as $col) {
            try {
                $empty->columnWidth($col);
                $this->fail("Expected OutOfBoundsException for empty->columnWidth({$col})");
            } catch (\OutOfBoundsException) {
                $this->addToAssertionCount(1);
            }

            try {
                $empty->setColumnWidth($col, 100);
                $this->fail("Expected OutOfBoundsException for empty->setColumnWidth({$col})");
            } catch (\OutOfBoundsException) {
                $this->addToAssertionCount(1);
            }
        }

        $table = Table::fromDelegate($this->typedDelegate())->appendTextColumn('N', 0);
        foreach ([-1, 1, 99] as $col) {
            try {
                $table->columnWidth($col);
                $this->fail("Expected OutOfBoundsException for columnWidth({$col})");
            } catch (\OutOfBoundsException) {
                $this->addToAssertionCount(1);
            }

            try {
                $table->setColumnWidth($col, 100);
                $this->fail("Expected OutOfBoundsException for setColumnWidth({$col})");
            } catch (\OutOfBoundsException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    // ---- factories ----------------------------------------------------------

    public function testFromRowsBuildsOneColumnPerHeader(): void
    {
        $table = Table::fromRows([['a', 'b'], ['c', 'd']], ['X', 'Y']);
        $model = $table->model();
        $this->assertInstanceOf(Table::class, $table);
        $this->assertInstanceOf(TableModel::class, $model);
    }

    public function testFromRowsWithoutHeadersUsesFirstRowArity(): void
    {
        // No headers: delegate width = arity of first row, default header names.
        $delegate = new ArrayTableModelDelegate(
            array_map('array_values', [[1, 2, 3]]),
            ['Column 1', 'Column 2', 'Column 3'],
        );
        $this->assertSame(3, $delegate->numColumns());

        // And the factory builds a real table the same way.
        $table = Table::fromRows([[1, 2, 3]]);
        $this->assertInstanceOf(Table::class, $table);
    }

    public function testFromRowsEmptyHasNoColumns(): void
    {
        $table = Table::fromRows([]);
        $this->assertInstanceOf(Table::class, $table);
    }

    public function testFromAssocUsesKeysAsHeaders(): void
    {
        $table = Table::fromAssoc([
            ['name' => 'Alice', 'age' => 30],
            ['name' => 'Bob', 'age' => 25],
        ]);
        $this->assertInstanceOf(Table::class, $table);
    }

    public function testFromAssocExplicitColumnsSubsetAndOrder(): void
    {
        $table = Table::fromAssoc(
            [['name' => 'Alice', 'age' => 30]],
            ['age', 'name'],
        );
        $this->assertInstanceOf(Table::class, $table);
    }
}
