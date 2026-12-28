<?php

declare(strict_types=1);

namespace Libui\Tests;

use Libui\Box;
use Libui\Button;
use Libui\Generated\Enum\Align;
use Libui\Generated\Enum\At;
use Libui\Grid;

/**
 * The hand-written Grid ergonomics sugar (appendAt/place) over the generated
 * 9-positional-arg append(), plus span and reference-child safety guards.
 */
final class GridTest extends LibuiTestCase
{
    public function testConstructorPaddedOption(): void
    {
        $unpadded = new Grid();
        $this->assertFalse($unpadded->padded());

        $padded = new Grid(padded: true);
        $this->assertTrue($padded->padded());
    }

    public function testAppendAtWithDefaults(): void
    {
        $grid = new Grid();
        $result = $grid->appendAt(new Button('a'), 0, 0);

        $this->assertSame($grid, $result);
    }

    public function testAppendAtWithBoolExpandAndAlign(): void
    {
        $grid = new Grid();
        $result = $grid->appendAt(new Button('b'), 1, 2, xspan: 2, hexpand: true, halign: Align::Center);

        $this->assertSame($grid, $result);
    }

    public function testPlaceIsASingleCellShorthand(): void
    {
        $grid = new Grid();
        $result = $grid->place(new Button('c'), 3, 4);

        $this->assertSame($grid, $result);
    }

    public function testAppendAndAppendAtRejectNonPositiveSpansWithoutAdoptingChild(): void
    {
        $grid = new Grid();
        $button = new Button('reusable');

        foreach ([[0, 1], [1, 0], [-1, 1], [1, -2], [0, 0]] as [$xspan, $yspan]) {
            try {
                $grid->append($button, 0, 0, $xspan, $yspan, 0, Align::Fill, 0, Align::Fill);
                $this->fail("Expected InvalidArgumentException for Grid::append span {$xspan}x{$yspan}.");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }

            try {
                $grid->appendAt($button, 0, 0, xspan: $xspan, yspan: $yspan);
                $this->fail("Expected InvalidArgumentException for Grid::appendAt span {$xspan}x{$yspan}.");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        // Because every rejected call left $button detached, placing it now succeeds.
        $this->assertSame($grid, $grid->place($button, 0, 0));
    }

    public function testInsertAtRejectsNonPositiveSpansWithoutAdoptingChild(): void
    {
        $grid = new Grid();
        $anchor = new Button('anchor');
        $candidate = new Button('candidate');
        $grid->place($anchor, 0, 0);

        foreach ([[0, 1], [1, 0], [-1, 2], [2, -1]] as [$xspan, $yspan]) {
            try {
                $grid->insertAt($candidate, $anchor, At::Trailing, $xspan, $yspan, 0, Align::Fill, 0, Align::Fill);
                $this->fail("Expected InvalidArgumentException for Grid::insertAt span {$xspan}x{$yspan}.");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame($grid, $grid->insertAt($candidate, $anchor, At::Trailing, 1, 1, 0, Align::Fill, 0, Align::Fill));
    }

    public function testInsertAtRejectsForeignUnattachedAndDestroyedExistingControl(): void
    {
        $grid = new Grid();
        $otherGrid = new Grid();
        $otherBox = new Box();

        $inOtherGrid = new Button('other-grid');
        $otherGrid->place($inOtherGrid, 0, 0);

        $inOtherBox = new Button('other-box');
        $otherBox->append($inOtherBox);

        $unattached = new Button('unattached');
        $destroyed = new Button('destroyed');
        $destroyed->destroy();

        $candidate = new Button('candidate');

        foreach ([$inOtherGrid, $inOtherBox, $unattached, $destroyed] as $foreignExisting) {
            try {
                $grid->insertAt($candidate, $foreignExisting, At::Bottom, 1, 1, 0, Align::Fill, 0, Align::Fill);
                $this->fail('Expected LogicException for non-owned existing control in Grid::insertAt().');
            } catch (\LogicException) {
                $this->addToAssertionCount(1);
            }
        }

        // Candidate was never adopted by any failed call.
        $this->assertSame($grid, $grid->place($candidate, 0, 0));
    }
}
