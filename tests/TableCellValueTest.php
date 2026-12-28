<?php

declare(strict_types=1);

namespace Libui\Tests;

use Libui\Color;
use Libui\Ffi;
use Libui\Generated\Enum\TableValueType;
use Libui\Image;
use Libui\TableModel;
use Libui\TableModelDelegate;
use Libui\Tests\Support\SwallowFilter;

/**
 * The CellValue marshaller in {@see TableModel} must mint the right uiTableValue
 * per column type: Int, String, Image, and Color. We drive the retained
 * 'CellValue' trampoline directly and assert libui reports the expected type
 * back via uiTableValueGetType.
 */
final class TableCellValueTest extends LibuiTestCase
{
    /** @return array<string, callable> */
    private function callbacks(TableModel $model): array
    {
        $prop = new \ReflectionProperty(TableModel::class, 'callbacks');

        return $prop->getValue($model);
    }

    private function cellValueType(TableModel $model, int $row, int $column): int
    {
        $ffi = Ffi::get();
        $value = $this->callbacks($model)['CellValue'](null, null, $row, $column);
        $this->assertNotNull($value);

        try {
            return $ffi->uiTableValueGetType($value);
        } finally {
            $ffi->uiFreeTableValue($value);
        }
    }

    private function withMutedStderr(callable $body): void
    {
        if (! in_array('libui.swallow', stream_get_filters(), true)) {
            stream_filter_register('libui.swallow', SwallowFilter::class);
        }

        $filter = stream_filter_append(\STDERR, 'libui.swallow', \STREAM_FILTER_WRITE);

        try {
            $body();
        } finally {
            if ($filter !== false) {
                stream_filter_remove($filter);
            }
        }
    }

    private function model(TableModelDelegate $delegate): TableModel
    {
        return new TableModel($delegate);
    }

    public function testStringColumnYieldsStringValue(): void
    {
        $d = new class extends TableModelDelegate {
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
                return 'hi';
            }
        };
        $this->assertSame(TableValueType::String->value, $this->cellValueType($this->model($d), 0, 0));
    }

    public function testIntColumnYieldsIntValue(): void
    {
        $d = new class extends TableModelDelegate {
            public function numColumns(): int
            {
                return 1;
            }

            public function numRows(): int
            {
                return 1;
            }

            public function columnType(int $column): TableValueType
            {
                return TableValueType::Int;
            }

            public function cellValue(int $row, int $column): int
            {
                return 5;
            }
        };
        $this->assertSame(TableValueType::Int->value, $this->cellValueType($this->model($d), 0, 0));
    }

    public function testColorColumnYieldsColorValue(): void
    {
        $d = new class extends TableModelDelegate {
            public function numColumns(): int
            {
                return 1;
            }

            public function numRows(): int
            {
                return 1;
            }

            public function columnType(int $column): TableValueType
            {
                return TableValueType::Color;
            }

            public function cellValue(int $row, int $column): Color
            {
                return Color::rgb(0xFF_0000);
            }
        };
        $this->assertSame(TableValueType::Color->value, $this->cellValueType($this->model($d), 0, 0));
    }

    public function testImageColumnYieldsImageValue(): void
    {
        $image = new Image(4.0, 4.0);
        $d = new class($image) extends TableModelDelegate {
            public function __construct(
                private Image $image,
            ) {}

            public function numColumns(): int
            {
                return 1;
            }

            public function numRows(): int
            {
                return 1;
            }

            public function columnType(int $column): TableValueType
            {
                return TableValueType::Image;
            }

            public function cellValue(int $row, int $column): Image
            {
                return $this->image;
            }
        };
        $this->withMutedStderr(function () use ($d): void {
            $this->assertSame(TableValueType::Image->value, $this->cellValueType($this->model($d), 0, 0));
        });
    }

    public function testImageColumnWithFreedImageYieldsFallbackImageValue(): void
    {
        $image = new Image(4.0, 4.0);
        $image->free();

        $d = new class($image) extends TableModelDelegate {
            public function __construct(
                private Image $image,
            ) {}

            public function numColumns(): int
            {
                return 1;
            }

            public function numRows(): int
            {
                return 1;
            }

            public function columnType(int $column): TableValueType
            {
                return TableValueType::Image;
            }

            public function cellValue(int $row, int $column): Image
            {
                return $this->image;
            }
        };

        $this->withMutedStderr(function () use ($d): void {
            $this->assertSame(TableValueType::Image->value, $this->cellValueType($this->model($d), 0, 0));
        });
    }

    public function testColorColumnWithNullYieldsNoValue(): void
    {
        $d = new class extends TableModelDelegate {
            public function numColumns(): int
            {
                return 1;
            }

            public function numRows(): int
            {
                return 1;
            }

            public function columnType(int $column): TableValueType
            {
                return TableValueType::Color;
            }

            public function cellValue(int $row, int $column): null
            {
                return null;
            }
        };
        $prop = new \ReflectionProperty(TableModel::class, 'callbacks');
        /** @var array<string,callable> $callbacks */
        $callbacks = $prop->getValue($this->model($d));
        $this->assertNull($callbacks['CellValue'](null, null, 0, 0));
    }

    public function testSetCellValueInvokesCellValueChangedAfterSetCellValue(): void
    {
        $d = new class extends TableModelDelegate {
            /** @var list<array{string, int, int, mixed}> */
            public array $events = [];

            public function numColumns(): int
            {
                return 2;
            }

            public function numRows(): int
            {
                return 1;
            }

            public function cellValue(int $row, int $column): string
            {
                return '';
            }

            public function setCellValue(int $row, int $column, mixed $value): void
            {
                $this->events[] = ['set', $row, $column, $value];
            }

            public function cellValueChanged(int $row, int $column): void
            {
                $this->events[] = ['changed', $row, $column, null];
            }
        };

        $model = $this->model($d);
        $prop = new \ReflectionProperty(TableModel::class, 'callbacks');
        /** @var array<string, callable> $callbacks */
        $callbacks = $prop->getValue($model);

        $ffi = \Libui\Ffi::get();
        $strVal = $ffi->uiNewTableValueString('edited');
        try {
            $callbacks['SetCellValue'](null, null, 0, 1, $strVal);
        } finally {
            $ffi->uiFreeTableValue($strVal);
        }

        $intVal = $ffi->uiNewTableValueInt(42);
        try {
            $callbacks['SetCellValue'](null, null, 0, 0, $intVal);
        } finally {
            $ffi->uiFreeTableValue($intVal);
        }

        $callbacks['SetCellValue'](null, null, 0, 0, null);

        $this->assertSame(
            [
                ['set',     0, 1, 'edited'],
                ['changed', 0, 1, null],
                ['set',     0, 0, 42],
                ['changed', 0, 0, null],
                ['set',     0, 0, null],
                ['changed', 0, 0, null],
            ],
            $d->events,
        );
    }

    public function testThrowingCellValueReturnsTypedNonNullFallbacks(): void
    {
        $d = new class extends TableModelDelegate {
            public function numColumns(): int
            {
                return 4;
            }

            public function numRows(): int
            {
                return 1;
            }

            public function columnType(int $column): TableValueType
            {
                return match ($column) {
                    0 => TableValueType::String,
                    1 => TableValueType::Int,
                    2 => TableValueType::Image,
                    default => TableValueType::Color,
                };
            }

            public function cellValue(int $row, int $column): string|int|bool|Color|Image|null
            {
                throw new \RuntimeException("boom col {$column}");
            }
        };

        $model = $this->model($d);
        $callbacks = $this->callbacks($model);
        $ffi = Ffi::get();

        $this->withMutedStderr(function () use ($callbacks, $ffi): void {
            // String column -> valid empty uiTableValueString (never NULL)
            $strVal = $callbacks['CellValue'](null, null, 0, 0);
            $this->assertNotNull($strVal);
            try {
                $this->assertSame(TableValueType::String->value, $ffi->uiTableValueGetType($strVal));
                $raw = $ffi->uiTableValueString($strVal);
                $this->assertSame('', $raw instanceof \FFI\CData ? Ffi::borrowedString($raw) : (string) $raw);
            } finally {
                $ffi->uiFreeTableValue($strVal);
            }

            // Int column -> valid 0 uiTableValueInt (never NULL)
            $intVal = $callbacks['CellValue'](null, null, 0, 1);
            $this->assertNotNull($intVal);
            try {
                $this->assertSame(TableValueType::Int->value, $ffi->uiTableValueGetType($intVal));
                $this->assertSame(0, $ffi->uiTableValueInt($intVal));
            } finally {
                $ffi->uiFreeTableValue($intVal);
            }

            // Image column -> valid fallback uiTableValueImage (never NULL)
            $imgVal = $callbacks['CellValue'](null, null, 0, 2);
            $this->assertNotNull($imgVal);
            try {
                $this->assertSame(TableValueType::Image->value, $ffi->uiTableValueGetType($imgVal));
            } finally {
                $ffi->uiFreeTableValue($imgVal);
            }

            // Color column -> null is the ONLY type libui NULL-guards
            $this->assertNull($callbacks['CellValue'](null, null, 0, 3));
        });
    }

    public function testThrowingColumnTypeFallsBackToStringValue(): void
    {
        $d = new class extends TableModelDelegate {
            public function numColumns(): int
            {
                return 1;
            }

            public function numRows(): int
            {
                return 1;
            }

            public function columnType(int $column): TableValueType
            {
                throw new \RuntimeException('broken columnType');
            }

            public function cellValue(int $row, int $column): string
            {
                return 'fallback-ok';
            }
        };

        $model = $this->model($d);
        $callbacks = $this->callbacks($model);
        $ffi = Ffi::get();

        $this->withMutedStderr(function () use ($callbacks, $ffi): void {
            $this->assertSame(TableValueType::String->value, $callbacks['ColumnType'](null, null, 0));

            $val = $callbacks['CellValue'](null, null, 0, 0);
            $this->assertNotNull($val);
            try {
                $this->assertSame(TableValueType::String->value, $ffi->uiTableValueGetType($val));
                $raw = $ffi->uiTableValueString($val);
                $this->assertSame('fallback-ok', $raw instanceof \FFI\CData ? Ffi::borrowedString($raw) : (string) $raw);
            } finally {
                $ffi->uiFreeTableValue($val);
            }
        });
    }

    public function testNonConvertibleCellValuesCoerceCleanlyWithoutError(): void
    {
        $color = Color::white();
        $d = new class($color) extends TableModelDelegate {
            public function __construct(
                private Color $color,
            ) {}

            public function numColumns(): int
            {
                return 2;
            }

            public function numRows(): int
            {
                return 3;
            }

            public function columnType(int $column): TableValueType
            {
                return $column === 0 ? TableValueType::String : TableValueType::Int;
            }

            public function cellValue(int $row, int $column): bool|Color|null
            {
                return match ($row) {
                    0 => $this->color,
                    1 => null,
                    default => true,
                };
            }
        };

        $model = $this->model($d);
        $callbacks = $this->callbacks($model);
        $ffi = Ffi::get();

        // Row 0: Color on String column -> '' ; Color on Int column -> 0 (no Error/warning)
        $s0 = $callbacks['CellValue'](null, null, 0, 0);
        $this->assertNotNull($s0);
        try {
            $raw = $ffi->uiTableValueString($s0);
            $this->assertSame('', $raw instanceof \FFI\CData ? Ffi::borrowedString($raw) : (string) $raw);
        } finally {
            $ffi->uiFreeTableValue($s0);
        }

        $i0 = $callbacks['CellValue'](null, null, 0, 1);
        $this->assertNotNull($i0);
        try {
            $this->assertSame(0, $ffi->uiTableValueInt($i0));
        } finally {
            $ffi->uiFreeTableValue($i0);
        }

        // Row 1: null on String -> '', null on Int -> 0
        $s1 = $callbacks['CellValue'](null, null, 1, 0);
        $this->assertNotNull($s1);
        try {
            $raw = $ffi->uiTableValueString($s1);
            $this->assertSame('', $raw instanceof \FFI\CData ? Ffi::borrowedString($raw) : (string) $raw);
        } finally {
            $ffi->uiFreeTableValue($s1);
        }

        $i1 = $callbacks['CellValue'](null, null, 1, 1);
        $this->assertNotNull($i1);
        try {
            $this->assertSame(0, $ffi->uiTableValueInt($i1));
        } finally {
            $ffi->uiFreeTableValue($i1);
        }

        // Row 2: bool true on Int -> 1
        $i2 = $callbacks['CellValue'](null, null, 2, 1);
        $this->assertNotNull($i2);
        try {
            $this->assertSame(1, $ffi->uiTableValueInt($i2));
        } finally {
            $ffi->uiFreeTableValue($i2);
        }
    }

    public function testNegativeNumColumnsAndNumRowsAreClampedToZero(): void
    {
        $d = new class extends TableModelDelegate {
            public function numColumns(): int
            {
                return -5;
            }

            public function numRows(): int
            {
                return -3;
            }

            public function cellValue(int $row, int $column): string
            {
                return '';
            }
        };

        $model = $this->model($d);
        $callbacks = $this->callbacks($model);

        $this->assertSame(0, $callbacks['NumColumns'](null, null));
        $this->assertSame(0, $callbacks['NumRows'](null, null));
        $this->assertSame(0, $model->numColumns());
        $this->assertSame(0, $model->numRows());
    }
}
