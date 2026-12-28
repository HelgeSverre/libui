<?php

declare(strict_types=1);

namespace Libui\Tests;

use Libui\Control;
use Libui\Generated\Enum\TableSelectionMode;
use Libui\Table;
use Libui\TableModelDelegate;
use Libui\Tests\Support\SwallowFilter;
use PHPUnit\Framework\Attributes\Group;

/**
 * Selection-mode and row-selection round trips on a live Table.
 *
 * Pins three bugs: setSelectionMode passed the enum object (not its int value),
 * selectionMode() returned a raw int where the signature promised the enum, and
 * setSelectedRows() was a no-op stub.
 */
#[Group('smoke')]
final class TableSelectionTest extends LibuiTestCase
{
    private function makeTable(int $rows = 5): Table
    {
        $delegate = new class($rows) extends TableModelDelegate {
            public function __construct(
                private int $rows,
            ) {}

            public function numColumns(): int
            {
                return 1;
            }

            public function numRows(): int
            {
                return $this->rows;
            }

            public function cellValue(int $row, int $column): string
            {
                return "row{$row}";
            }
        };

        $table = Table::fromDelegate($delegate);
        $table->appendTextColumn('Name', 0);
        return $table;
    }

    public function testSelectionModeRoundTrip(): void
    {
        $table = $this->makeTable();

        $table->setSelectionMode(TableSelectionMode::ZeroOrMany);
        $this->assertSame(TableSelectionMode::ZeroOrMany, $table->selectionMode());

        $table->setSelectionMode(TableSelectionMode::One);
        $this->assertSame(TableSelectionMode::One, $table->selectionMode());
    }

    public function testSetSelectedRowsSelectsThem(): void
    {
        $table = $this->makeTable();
        $table->setSelectionMode(TableSelectionMode::ZeroOrMany);

        $table->setSelectedRows([1, 3]);
        $this->assertSame([1, 3], $table->selectedRows());
    }

    public function testSetSelectedRowsEmptyClearsSelection(): void
    {
        $table = $this->makeTable();
        $table->setSelectionMode(TableSelectionMode::ZeroOrMany);

        $table->setSelectedRows([2]);
        $this->assertSame([2], $table->selectedRows());

        $table->setSelectedRows([]);
        $this->assertSame([], $table->selectedRows());
    }

    public function testSetSelectedRowsRejectsOutOfBoundsIndices(): void
    {
        $table = $this->makeTable(5);
        $table->setSelectionMode(TableSelectionMode::ZeroOrMany);

        foreach ([[-1], [5], [0, 99]] as $badRows) {
            try {
                $table->setSelectedRows($badRows);
                $this->fail('Expected OutOfBoundsException for out-of-bounds selection');
            } catch (\OutOfBoundsException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testSetSelectedRowsRejectsNonIntElement(): void
    {
        $table = $this->makeTable(5);
        $table->setSelectionMode(TableSelectionMode::ZeroOrMany);

        $this->expectException(\InvalidArgumentException::class);
        /** @phpstan-ignore argument.type */
        $table->setSelectedRows(['0']);
    }

    public function testOnSelectionChangedForwardsTableAndGuardsExceptions(): void
    {
        $table = $this->makeTable();

        $seen = null;
        $this->assertSame($table, $table->onSelectionChanged(static function (Table $t) use (&$seen): void {
            $seen = $t;
        }));

        $prop = new \ReflectionProperty(Control::class, 'callbacks');
        /** @var list<callable> $callbacks */
        $callbacks = $prop->getValue();
        $trampoline = $callbacks[array_key_last($callbacks)];
        $trampoline($table->handle(), null);
        $this->assertSame($table, $seen);

        // A throwing callback must be caught inside the trampoline rather than escaping into C.
        $table->onSelectionChanged(static function (): void {
            throw new \RuntimeException('selection callback error');
        });
        /** @var list<callable> $callbacks */
        $callbacks = $prop->getValue();
        $throwingTrampoline = $callbacks[array_key_last($callbacks)];

        if (! in_array('libui.swallow', stream_get_filters(), true)) {
            stream_filter_register('libui.swallow', SwallowFilter::class);
        }
        $filter = stream_filter_append(\STDERR, 'libui.swallow', \STREAM_FILTER_WRITE);
        try {
            $throwingTrampoline($table->handle(), null);
        } finally {
            if ($filter !== false) {
                stream_filter_remove($filter);
            }
        }
    }

    /**
     * libui exposes no headless "click a row" API, so we verify the trampoline
     * structurally: register the handler, then drive the retained C trampoline
     * with a fabricated (sender, row, data) and assert the user callback saw
     * (Table, int row). The real row index is the C int the trampoline forwards.
     */
    public function testOnRowClickedForwardsRowIndex(): void
    {
        $table = $this->makeTable();

        $seen = null;
        $table->onRowClicked(static function (Table $t, int $row) use (&$seen, $table): void {
            $seen = [$t === $table, $row];
        });

        $this->invokeLastTrampoline($table, 3);
        $this->assertSame([true, 3], $seen);
    }

    public function testOnRowDoubleClickedForwardsRowIndex(): void
    {
        $table = $this->makeTable();

        $seen = null;
        $table->onRowDoubleClicked(static function (Table $t, int $row) use (&$seen): void {
            $seen = $row;
        });

        $this->invokeLastTrampoline($table, 7);
        $this->assertSame(7, $seen);
    }

    /** Pull the most-recently retained Control trampoline and call it like libui would. */
    private function invokeLastTrampoline(Table $table, int $row): void
    {
        $prop = new \ReflectionProperty(Control::class, 'callbacks');
        /** @var list<callable> $callbacks */
        $callbacks = $prop->getValue();
        $trampoline = $callbacks[array_key_last($callbacks)];
        $trampoline($table->handle(), $row, null);
    }
}
