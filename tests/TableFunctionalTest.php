<?php

declare(strict_types=1);

namespace Libui\Tests;

use Libui\ArrayTableModelDelegate;
use Libui\Color;
use Libui\Generated\Enum\SortIndicator;
use Libui\Generated\Enum\TableSelectionMode;
use Libui\Generated\Enum\TableValueType;
use Libui\Table;
use Libui\TableModel;
use Libui\TableModelDelegate;

/**
 * Functional tests for the Table widget and TableModel subsystem.
 * Tests beyond the leak detection that's already covered by TableModelTest.
 */
final class TableFunctionalTest extends LibuiTestCase
{
    // ========================================================================
    // TABLE MODEL DELEGATE TESTS
    // ========================================================================

    public function testTableModelDelegateConstructs(): void
    {
        $delegate = new class extends TableModelDelegate {
            public function numColumns(): int
            {
                return 1;
            }

            public function numRows(): int
            {
                return 1;
            }

            public function cellValue(int $row, int $column): string
            {
                return 'test';
            }
        };

        $this->assertInstanceOf(TableModelDelegate::class, $delegate);
    }

    public function testTableModelDelegateNumColumns(): void
    {
        $delegate = new class extends TableModelDelegate {
            public function numColumns(): int
            {
                return 3;
            }

            public function numRows(): int
            {
                return 1;
            }

            public function cellValue(int $row, int $column): string
            {
                return 'test';
            }
        };

        $this->assertSame(3, $delegate->numColumns());
    }

    public function testTableModelDelegateNumRows(): void
    {
        $delegate = new class extends TableModelDelegate {
            public function numColumns(): int
            {
                return 1;
            }

            public function numRows(): int
            {
                return 5;
            }

            public function cellValue(int $row, int $column): string
            {
                return 'test';
            }
        };

        $this->assertSame(5, $delegate->numRows());
    }

    public function testTableModelDelegateCellValue(): void
    {
        $data = [['A1', 'B1'], ['A2', 'B2']];

        $delegate = new class($data) extends TableModelDelegate {
            /** @param list<list<string>> $data */
            public function __construct(
                private array $data,
            ) {}

            public function numColumns(): int
            {
                return 2;
            }

            public function numRows(): int
            {
                return count($this->data);
            }

            public function cellValue(int $row, int $column): string
            {
                return $this->data[$row][$column];
            }
        };

        $this->assertSame('A1', $delegate->cellValue(0, 0));
        $this->assertSame('B1', $delegate->cellValue(0, 1));
        $this->assertSame('A2', $delegate->cellValue(1, 0));
        $this->assertSame('B2', $delegate->cellValue(1, 1));
    }

    public function testTableModelDelegateSetCellValue(): void
    {
        $data = [['A1']];

        $delegate = new class($data) extends TableModelDelegate {
            /** @param list<list<string>> $data */
            public function __construct(
                private array &$data,
            ) {}

            public function numColumns(): int
            {
                return 1;
            }

            public function numRows(): int
            {
                return count($this->data);
            }

            public function cellValue(int $row, int $column): string
            {
                return $this->data[$row][$column];
            }

            public function setCellValue(int $row, int $column, mixed $value): void
            {
                $this->data[$row][$column] = $value;
            }
        };

        $delegate->setCellValue(0, 0, 'New Value');
        $this->assertSame('New Value', $data[0][0]);
    }

    // ========================================================================
    // TABLE MODEL TESTS
    // ========================================================================

    public function testTableModelConstructs(): void
    {
        $delegate = new class extends TableModelDelegate {
            public function numColumns(): int
            {
                return 1;
            }

            public function numRows(): int
            {
                return 1;
            }

            public function cellValue(int $row, int $column): string
            {
                return 'test';
            }
        };

        $model = TableModel::fromDelegate($delegate);
        $this->assertInstanceOf(TableModel::class, $model);
    }

    public function testTableModelHandle(): void
    {
        $delegate = new class extends TableModelDelegate {
            public function numColumns(): int
            {
                return 1;
            }

            public function numRows(): int
            {
                return 1;
            }

            public function cellValue(int $row, int $column): string
            {
                return 'test';
            }
        };

        $model = TableModel::fromDelegate($delegate);
        $handle = $model->handle();

        $this->assertInstanceOf(\FFI\CData::class, $handle);
        $this->assertFalse(\FFI::isNull($handle));
    }

    public function testTableModelFree(): void
    {
        $delegate = new class extends TableModelDelegate {
            public function numColumns(): int
            {
                return 1;
            }

            public function numRows(): int
            {
                return 1;
            }

            public function cellValue(int $row, int $column): string
            {
                return 'test';
            }
        };

        $model = TableModel::fromDelegate($delegate);
        $model->free();

        $this->expectException(\LogicException::class);
        $model->handle();
    }

    // ========================================================================
    // TABLE WIDGET TESTS
    // Note: These require Ffi::init() which needs libui loaded
    // ========================================================================

    public function testTableConstructsWithoutLibui(): void
    {
        // We can test that the class exists and has the expected factory methods
        $reflection = new \ReflectionClass(Table::class);
        $this->assertTrue($reflection->hasMethod('fromModel'));
        $this->assertTrue($reflection->hasMethod('fromDelegate'));
    }

    public function testTableColumnTypes(): void
    {
        // Verify the TableValueType enum has all expected values
        $this->assertSame(0, TableValueType::String->value);
        $this->assertSame(1, TableValueType::Image->value);
        $this->assertSame(2, TableValueType::Int->value);
        $this->assertSame(3, TableValueType::Color->value);
    }

    public function testTableSelectionModes(): void
    {
        $this->assertSame(0, TableSelectionMode::None->value);
        $this->assertSame(1, TableSelectionMode::ZeroOrOne->value);
        $this->assertSame(2, TableSelectionMode::One->value);
        $this->assertSame(3, TableSelectionMode::ZeroOrMany->value);
    }

    public function testSortIndicators(): void
    {
        $this->assertSame(0, SortIndicator::None->value);
        $this->assertSame(1, SortIndicator::Ascending->value);
        $this->assertSame(2, SortIndicator::Descending->value);
    }

    // ========================================================================
    // TABLE MODEL DELEGATE WITH ALL METHODS
    // ========================================================================

    public function testTableModelDelegateWithAllOptionalMethods(): void
    {
        $delegate = new class extends TableModelDelegate {
            public function numColumns(): int
            {
                return 2;
            }

            public function numRows(): int
            {
                return 3;
            }

            public function cellValue(int $row, int $column): string
            {
                return "Row {$row}, Col {$column}";
            }

            public function setCellValue(int $row, int $column, mixed $value): void
            {
                // Optional: implement if editable
            }

            public function cellValueChanged(int $row, int $column): void
            {
                // Optional: handle cell value changes
            }
        };

        $this->assertInstanceOf(TableModelDelegate::class, $delegate);
        $this->assertSame(2, $delegate->numColumns());
        $this->assertSame(3, $delegate->numRows());
        $this->assertSame('Row 0, Col 0', $delegate->cellValue(0, 0));
    }

    public function testTableModelDelegateDefaultImplementations(): void
    {
        $delegate = new class extends TableModelDelegate {
            public function numColumns(): int
            {
                return 1;
            }

            public function numRows(): int
            {
                return 1;
            }

            public function cellValue(int $row, int $column): string
            {
                return 'test';
            }

            // The base class provides default implementations for optional methods
        };

        // These should not throw - they use the default implementations
        $delegate->cellValueChanged(0, 0);
        $delegate->setCellValue(0, 0, 'new');
        $this->assertSame('test', $delegate->cellValue(0, 0));
    }

    // ========================================================================
    // TABLE WITH DELEGATE TESTS
    // ========================================================================

    public function testTableFromDelegate(): void
    {
        $delegate = new class extends TableModelDelegate {
            public function numColumns(): int
            {
                return 2;
            }

            public function numRows(): int
            {
                return 10;
            }

            public function cellValue(int $row, int $column): string
            {
                return "R{$row},C{$column}";
            }
        };

        $method = new \ReflectionMethod(Table::class, 'fromDelegate');
        $this->assertTrue($method->isStatic());
        $this->assertSame(2, $delegate->numColumns());
    }

    public function testTableFromModel(): void
    {
        $delegate = new class extends TableModelDelegate {
            public function numColumns(): int
            {
                return 1;
            }

            public function numRows(): int
            {
                return 1;
            }

            public function cellValue(int $row, int $column): string
            {
                return 'test';
            }
        };

        $model = TableModel::fromDelegate($delegate);

        $method = new \ReflectionMethod(Table::class, 'fromModel');
        $this->assertTrue($method->isStatic());
        $this->assertFalse(\FFI::isNull($model->handle()));
    }

    // ========================================================================
    // MEMORY MANAGEMENT TESTS
    // ========================================================================

    public function testTableModelFreeIsIdempotent(): void
    {
        $delegate = new class extends TableModelDelegate {
            public function numColumns(): int
            {
                return 1;
            }

            public function numRows(): int
            {
                return 1;
            }

            public function cellValue(int $row, int $column): string
            {
                return 'test';
            }
        };

        $model = TableModel::fromDelegate($delegate);

        // Free multiple times - should be safe
        $model->free();
        $model->free();

        $this->expectException(\LogicException::class);
        $model->handle();
    }

    public function testTableModelDelegateCanHoldState(): void
    {
        $data = [
            ['Name' => 'Alice', 'Age' => '30'],
            ['Name' => 'Bob', 'Age' => '25'],
        ];

        $delegate = new class($data) extends TableModelDelegate {
            /** @param list<array<string, string>> $data */
            public function __construct(
                private array $data,
            ) {}

            public function numColumns(): int
            {
                return 2;
            }

            public function numRows(): int
            {
                return count($this->data);
            }

            public function cellValue(int $row, int $column): string
            {
                $keys = array_keys($this->data[$row]);
                return $this->data[$row][$keys[$column]];
            }

            public function columnName(int $column): string
            {
                $keys = array_keys($this->data[0]);
                return $keys[$column];
            }
        };

        $this->assertSame(2, $delegate->numColumns());
        $this->assertSame(2, $delegate->numRows());
        $this->assertSame('Alice', $delegate->cellValue(0, 0));
        $this->assertSame('30', $delegate->cellValue(0, 1));
        $this->assertSame('Name', $delegate->columnName(0));
        $this->assertSame('Age', $delegate->columnName(1));
    }

    // ========================================================================
    // EDGE CASES
    // ========================================================================

    public function testTableModelDelegateWithEmptyTable(): void
    {
        $delegate = new class extends TableModelDelegate {
            public function numColumns(): int
            {
                return 0;
            }

            public function numRows(): int
            {
                return 0;
            }

            public function cellValue(int $row, int $column): string
            {
                return '';
            }
        };

        $this->assertSame(0, $delegate->numColumns());
        $this->assertSame(0, $delegate->numRows());
    }

    public function testTableModelDelegateWithSingleCell(): void
    {
        $delegate = new class extends TableModelDelegate {
            public function numColumns(): int
            {
                return 1;
            }

            public function numRows(): int
            {
                return 1;
            }

            public function cellValue(int $row, int $column): string
            {
                return 'Single Cell';
            }
        };

        $this->assertSame(1, $delegate->numColumns());
        $this->assertSame(1, $delegate->numRows());
        $this->assertSame('Single Cell', $delegate->cellValue(0, 0));
    }

    public function testTableModelDelegateWithLargeTable(): void
    {
        $delegate = new class extends TableModelDelegate {
            public function numColumns(): int
            {
                return 100;
            }

            public function numRows(): int
            {
                return 1000;
            }

            public function cellValue(int $row, int $column): string
            {
                return "({$row},{$column})";
            }
        };

        $this->assertSame(100, $delegate->numColumns());
        $this->assertSame(1000, $delegate->numRows());
        $this->assertSame('(50,50)', $delegate->cellValue(50, 50));
        $this->assertSame('(999,99)', $delegate->cellValue(999, 99));
    }

    public function testConstructTableWithFreedModelThrows(): void
    {
        $model = new TableModel(new ArrayTableModelDelegate([['a']], ['Col']));
        $model->free();

        $this->expectException(\LogicException::class);
        new Table($model);
    }

    public function testFromModelConstructsTableWithAndWithoutRowBackground(): void
    {
        $model = new TableModel(new ArrayTableModelDelegate(
            [['a', Color::white()]],
            ['Text', 'Bg'],
            [1 => TableValueType::Color],
        ));

        $plain = Table::fromModel($model)->appendTextColumn('Text', 0);
        $this->assertSame($model, $plain->model());

        $colored = Table::fromModel($model, rowBackgroundModelColumn: 1)->appendTextColumn('Text', 0);
        $this->assertSame($model, $colored->model());
    }

    public function testHeaderVisibleRoundTrip(): void
    {
        $table = Table::fromRows([['a']], ['Col']);
        $this->assertSame($table, $table->setHeaderVisible(false));
        $this->assertFalse($table->headerVisible());

        $this->assertSame($table, $table->setHeaderVisible(true));
        $this->assertTrue($table->headerVisible());
    }

    public function testRowNotificationMethodsAcceptValidIndices(): void
    {
        $rows = [['a'], ['b']];
        $delegate = new class($rows) extends TableModelDelegate {
            /** @param list<list<string>> $rows */
            public function __construct(
                public array $rows,
            ) {}

            public function numColumns(): int
            {
                return 1;
            }

            public function numRows(): int
            {
                return \count($this->rows);
            }

            public function cellValue(int $row, int $column): string
            {
                return $this->rows[$row][$column];
            }
        };

        $model = new TableModel($delegate);
        $table = Table::fromModel($model)->appendTextColumn('Col', 0);

        // Mutate before notifying (index < numRows) and notify before mutating (index === numRows).
        $delegate->rows[] = ['c'];
        $model->rowInserted(2);

        $delegate->rows[1] = ['B'];
        $model->rowChanged(1);

        array_pop($delegate->rows);
        $model->rowDeleted(2);

        // Append-at-end index === numRows is also permitted when caller notifies before mutating.
        $model->rowInserted(2);
        $delegate->rows[] = ['d'];

        // Delete with index < numRows (notify before mutating).
        $model->rowDeleted(2);
        array_pop($delegate->rows);

        $this->assertSame(2, $model->numRows());
        $this->assertSame($model, $table->model());
    }

    public function testRowNotificationMethodsRejectOutOfBoundsIndices(): void
    {
        $model = new TableModel(new ArrayTableModelDelegate([['a'], ['b']], ['Col']));

        foreach ([-1, 3, 99] as $badIndex) {
            try {
                $model->rowInserted($badIndex);
                $this->fail("Expected OutOfBoundsException for rowInserted({$badIndex})");
            } catch (\OutOfBoundsException) {
                $this->addToAssertionCount(1);
            }

            try {
                $model->rowDeleted($badIndex);
                $this->fail("Expected OutOfBoundsException for rowDeleted({$badIndex})");
            } catch (\OutOfBoundsException) {
                $this->addToAssertionCount(1);
            }
        }

        foreach ([-1, 2, 99] as $badIndex) {
            try {
                $model->rowChanged($badIndex);
                $this->fail("Expected OutOfBoundsException for rowChanged({$badIndex})");
            } catch (\OutOfBoundsException) {
                $this->addToAssertionCount(1);
            }
        }

        $emptyModel = new TableModel(new ArrayTableModelDelegate([], ['Col']));
        try {
            $emptyModel->rowChanged(0);
            $this->fail('Expected OutOfBoundsException for rowChanged(0) on empty model');
        } catch (\OutOfBoundsException) {
            $this->addToAssertionCount(1);
        }
    }

    public function testRowNotificationMethodsRejectFreedModel(): void
    {
        $model = new TableModel(new ArrayTableModelDelegate([['a']], ['Col']));
        $model->free();

        foreach (['rowInserted', 'rowChanged', 'rowDeleted'] as $method) {
            try {
                $model->{$method}(0);
                $this->fail("Expected LogicException for {$method}() on freed model");
            } catch (\LogicException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
