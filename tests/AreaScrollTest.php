<?php

declare(strict_types=1);

namespace Libui\Tests;

use Libui\Area;
use Libui\AreaDelegate;
use Libui\Generated\Enum\WindowResizeEdge;

/**
 * Live tests for Area scrolling and window-drag operations. These need a real
 * uiArea, so they extend {@see LibuiTestCase} (which runs uiInit()).
 */
final class AreaScrollTest extends LibuiTestCase
{
    public function testScrollingAreaHasNonNullHandle(): void
    {
        $area = $this->makeScrollingArea();

        $this->assertFalse(\FFI::isNull($area->handle()));
    }

    public function testScrollToDoesNotThrow(): void
    {
        $area = $this->makeScrollingArea();

        $result = $area->scrollTo(10.0, 20.0, 100.0, 50.0);

        $this->assertSame($area, $result);
        $this->assertFalse(\FFI::isNull($area->handle()));
    }

    public function testFluentAreaMethodsReturnSameInstance(): void
    {
        $area = $this->makeScrollingArea();

        $result = $area
            ->setSize(1200, 900)
            ->scrollTo(0.0, 100.0, 400.0, 300.0)
            ->queueRedrawAll();

        $this->assertSame($area, $result);
    }

    public function testBeginUserWindowMoveAndResizeThrowOutsideMouseDown(): void
    {
        $area = $this->makeScrollingArea();

        try {
            $area->beginUserWindowMove();
            $this->fail('Expected LogicException when calling beginUserWindowMove() outside mouse-down.');
        } catch (\LogicException) {
            $this->addToAssertionCount(1);
        }

        foreach (WindowResizeEdge::cases() as $edge) {
            try {
                $area->beginUserWindowResize($edge);
                $this->fail("Expected LogicException for beginUserWindowResize({$edge->name}) outside mouse-down.");
            } catch (\LogicException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testScrollingAreaConstructorRejectsNegativeDimensions(): void
    {
        $delegate = new class extends AreaDelegate {};

        foreach ([[-1, 100], [100, -1], [-10, -20]] as [$w, $h]) {
            try {
                Area::scrolling($delegate, $w, $h);
                $this->fail("Expected InvalidArgumentException for Area::scrolling({$w}, {$h}).");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $zero = Area::scrolling($delegate, 0, 0);
        $this->assertFalse(\FFI::isNull($zero->handle()));
    }

    public function testNonScrollingAreaRejectsSetSizeAndScrollTo(): void
    {
        $delegate = new class extends AreaDelegate {};
        $area = new Area($delegate);

        try {
            $area->setSize(400, 300);
            $this->fail('Expected LogicException from setSize() on a non-scrolling Area.');
        } catch (\LogicException) {
            $this->addToAssertionCount(1);
        }

        try {
            $area->scrollTo(0.0, 0.0, 100.0, 100.0);
            $this->fail('Expected LogicException from scrollTo() on a non-scrolling Area.');
        } catch (\LogicException) {
            $this->addToAssertionCount(1);
        }
    }

    public function testSetSizeRejectsNegativeDimensions(): void
    {
        $area = $this->makeScrollingArea();

        foreach ([[-1, 100], [100, -1], [-5, -5]] as [$w, $h]) {
            try {
                $area->setSize($w, $h);
                $this->fail("Expected InvalidArgumentException for setSize({$w}, {$h}).");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame($area, $area->setSize(0, 0));
    }

    public function testScrollToRejectsNonFiniteAndNegativeDimensions(): void
    {
        $area = $this->makeScrollingArea();

        $invalidCases = [
            [\NAN, 0.0, 10.0, 10.0],
            [0.0, \INF, 10.0, 10.0],
            [0.0, 0.0, -\INF, 10.0],
            [0.0, 0.0, 10.0, \NAN],
            [0.0, 0.0, -1.0, 10.0],
            [0.0, 0.0, 10.0, -0.5],
        ];

        foreach ($invalidCases as [$x, $y, $w, $h]) {
            try {
                $area->scrollTo($x, $y, $w, $h);
                $this->fail('Expected InvalidArgumentException for invalid scrollTo() arguments.');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame($area, $area->scrollTo(0.0, 0.0, 0.0, 0.0));
    }

    public function testDestroyedAreaRejectsSetSizeScrollToAndWindowDrag(): void
    {
        $area = $this->makeScrollingArea();
        $area->destroy();

        foreach ([
            static fn () => $area->setSize(100, 100),
            static fn () => $area->scrollTo(0.0, 0.0, 10.0, 10.0),
            $area->beginUserWindowMove(...),
            static fn () => $area->beginUserWindowResize(WindowResizeEdge::BottomRight),
        ] as $call) {
            try {
                $call();
                $this->fail('Expected LogicException on destroyed Area.');
            } catch (\LogicException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    private function makeScrollingArea(): Area
    {
        $delegate = new class extends AreaDelegate {};

        return Area::scrolling($delegate, 800, 600);
    }
}
