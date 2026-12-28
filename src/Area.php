<?php

declare(strict_types=1);

namespace Libui;

use Libui\Draw\DrawContext;
use Libui\Draw\Params\AreaDrawParams;
use Libui\Draw\Params\AreaKeyEvent;
use Libui\Draw\Params\AreaMouseEvent;
use Libui\Draw\Params\AreaScrollEvent;
use Libui\Generated\Enum\WindowResizeEdge;

/**
 * A custom-drawn surface, driven by an AreaDelegate.
 *
 * libui delivers draw/mouse/key events through a uiAreaHandler — a struct of C
 * function pointers. We build that struct, bind each field to a PHP closure
 * that marshals the event and calls the delegate, and keep both the struct and
 * the closures alive for the Area's lifetime (libui holds raw pointers to them).
 */
final class Area extends Control
{
    /** The uiAreaHandler struct; retained so libui's pointer stays valid. */
    private \FFI\CData $handler;

    private readonly bool $scrolling;

    private bool $inMouseDown = false;

    public function __construct(AreaDelegate $delegate, ?int $scrollWidth = null, ?int $scrollHeight = null)
    {
        Ffi::assertInitialized();
        $isScrolling = $scrollWidth !== null;
        $height = $scrollHeight ?? 0;
        if ($isScrolling && ($scrollWidth < 0 || $height < 0)) {
            throw new \InvalidArgumentException(
                "Scrolling Area dimensions must be non-negative, got {$scrollWidth}x{$height}.",
            );
        }
        $this->scrolling = $isScrolling;
        $ffi = Ffi::get();
        $this->handler = $this->makeHandler($delegate);

        $this->initializeHandle(
            $scrollWidth !== null
                ? $ffi->uiNewScrollingArea(\FFI::addr($this->handler), $scrollWidth, $height)
                : $ffi->uiNewArea(\FFI::addr($this->handler)),
        );

        $delegate->bindArea($this); // let the delegate call $this->redraw()
    }

    public static function scrolling(AreaDelegate $delegate, int $width, int $height): self
    {
        return new self($delegate, $width, $height);
    }

    public function queueRedrawAll(): static
    {
        Ffi::get()->uiAreaQueueRedrawAll($this->handle());
        return $this;
    }

    /**
     * Set the virtual size of a scrolling Area.
     *
     * @throws \LogicException If called on a non-scrolling Area or a destroyed Area.
     * @throws \InvalidArgumentException If $width or $height is negative.
     */
    public function setSize(int $width, int $height): static
    {
        $this->assertAlive();
        if (! $this->scrolling) {
            throw new \LogicException('Cannot call Area::setSize() on a non-scrolling Area.');
        }
        if ($width < 0 || $height < 0) {
            throw new \InvalidArgumentException("Area size must be non-negative, got {$width}x{$height}.");
        }
        Ffi::get()->uiAreaSetSize($this->handle(), $width, $height);
        return $this;
    }

    /**
     * Scroll a scrolling Area so the given rectangle is visible.
     *
     * Only valid on a scrolling Area (one built via {@see Area::scrolling()});
     * calling this on a non-scrolling Area throws {@see \LogicException}.
     *
     * @throws \LogicException If called on a non-scrolling Area or a destroyed Area.
     * @throws \InvalidArgumentException If coordinates/dimensions are non-finite or dimensions are negative.
     */
    public function scrollTo(float $x, float $y, float $width, float $height): static
    {
        $this->assertAlive();
        if (! $this->scrolling) {
            throw new \LogicException('Cannot call Area::scrollTo() on a non-scrolling Area.');
        }
        if (! \is_finite($x) || ! \is_finite($y) || ! \is_finite($width) || ! \is_finite($height)) {
            throw new \InvalidArgumentException('Area::scrollTo() coordinates and dimensions must be finite.');
        }
        if ($width < 0.0 || $height < 0.0) {
            throw new \InvalidArgumentException("Area::scrollTo() dimensions must be non-negative, got {$width}x{$height}.");
        }
        Ffi::get()->uiAreaScrollTo($this->handle(), $x, $y, $width, $height);
        return $this;
    }

    /**
     * Begin a user-driven move of the window containing this Area.
     *
     * MUST be called only from inside an {@see AreaDelegate::mouse()} handler
     * while a mouse button is held down (a "down" event). libui's Unix/GTK
     * backend hard-aborts the process if it is called at any other time, so
     * never invoke it outside a live mouse-down handler.
     */
    public function beginUserWindowMove(): void
    {
        $this->assertMouseDown();
        Ffi::get()->uiAreaBeginUserWindowMove($this->handle());
    }

    /**
     * Begin a user-driven resize of the window containing this Area from the
     * given edge.
     *
     * Subject to the same constraint as {@see beginUserWindowMove()}: call it
     * only from within an {@see AreaDelegate::mouse()} handler during a
     * mouse-down event, or libui's Unix/GTK backend aborts the process.
     */
    public function beginUserWindowResize(WindowResizeEdge $edge): void
    {
        $this->assertMouseDown();
        Ffi::get()->uiAreaBeginUserWindowResize($this->handle(), $edge->value);
    }

    private function assertMouseDown(): void
    {
        $this->assertAlive();
        if (! $this->inMouseDown) {
            throw new \LogicException('Window move/resize must start inside a native mouse-down callback.');
        }
    }

    private function makeHandler(AreaDelegate $delegate): \FFI\CData
    {
        $handler = Ffi::get()->new('uiAreaHandler');

        // libui's event loop calls these C function pointers; a PHP exception
        // escaping one is a hard fatal ("throwing from FFI callbacks is not
        // allowed"), so each is guarded and reports to STDERR instead.
        $handler->Draw = static::keep(static function ($ah, $area, $params) use ($delegate): void {
            self::guard(static function () use ($delegate, $params): void {
                $context = new DrawContext($params->Context);
                try {
                    $delegate->draw($context, AreaDrawParams::fromCData($params));
                } finally {
                    $context->invalidate();
                }
            });
        });
        $handler->MouseEvent = static::keep(function ($ah, $area, $event) use ($delegate): void {
            self::guard(function () use ($delegate, $event): void {
                $mouse = AreaMouseEvent::fromCData($event);
                $previous = $this->inMouseDown;
                $this->inMouseDown = $mouse->down !== 0;
                try {
                    $delegate->mouse($mouse);
                } finally {
                    $this->inMouseDown = $previous;
                }
            });
        });
        $handler->MouseCrossed = static::keep(static function ($ah, $area, $left) use ($delegate): void {
            self::guard(static fn () => $delegate->mouseCrossed($left !== 0));
        });
        $handler->DragBroken = static::keep(static function ($ah, $area) use ($delegate): void {
            self::guard($delegate->dragBroken(...));
        });
        $handler->KeyEvent = static::keep(static fn ($ah, $area, $event) => self::guard(static fn () => $delegate->key(AreaKeyEvent::fromCData($event)) ? 1 : 0) ?? 0);
        $handler->MouseScrolled = static::keep(static function ($ah, $area, $event) use ($delegate): void {
            self::guard(static fn () => $delegate->scroll(AreaScrollEvent::fromCData($event)));
        });

        return $handler;
    }

    /** Run a delegate callback, reporting any error without throwing into C. */
    private static function guard(callable $fn): mixed
    {
        try {
            return $fn();
        } catch (\Throwable $e) {
            fwrite(STDERR, "[Area] handler error: {$e->getMessage()}\n  at {$e->getFile()}:{$e->getLine()}\n");
            return null;
        }
    }
}
