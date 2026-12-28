<?php

declare(strict_types=1);

namespace Libui\Tests;

use Libui\Area;
use Libui\AreaDelegate;
use Libui\Control;
use Libui\Draw\DrawContext;
use Libui\Draw\Params\AreaDrawParams;
use Libui\Draw\Params\AreaKeyEvent;
use Libui\Draw\Params\AreaMouseEvent;
use Libui\Draw\Params\AreaScrollEvent;
use Libui\Ffi;
use Libui\Generated\Flags\Modifiers;
use Libui\Tests\Support\SwallowFilter;

/**
 * Live tests for the Area <-> AreaDelegate binding, parameter marshalling,
 * and native callback trampoline guards.
 */
final class AreaDelegateTest extends LibuiTestCase
{
    public function testAreaDelegateBindAreaStoresArea(): void
    {
        $delegate = new class extends AreaDelegate {};
        $area = new Area($delegate);

        $this->assertSame($area, $delegate->area());
    }

    public function testAreaBindsDelegateOnConstruct(): void
    {
        $delegate = new class extends AreaDelegate {};

        $this->assertNull($delegate->area());
        new Area($delegate);

        $this->assertInstanceOf(Area::class, $delegate->area());
    }

    public function testAreaDelegateRedrawCallsQueueRedrawAll(): void
    {
        $delegate = new class extends AreaDelegate {};
        $area = new Area($delegate);

        $this->assertSame($area, $delegate->area());
        $delegate->redraw();

        $this->assertSame($area, $delegate->area());
    }

    /**
     * Allocate a libui C struct and populate its dynamic FFI fields.
     *
     * @param array<string, mixed> $fields
     */
    private static function cStruct(string $type, array $fields = []): \FFI\CData
    {
        $struct = Ffi::get()->new($type);
        foreach ($fields as $field => $value) {
            $struct->{$field} = $value;
        }

        return $struct;
    }

    public function testAreaMouseEventFromCDataMapsEveryField(): void
    {
        $raw = self::cStruct('uiAreaMouseEvent', [
            'X' => 15.5,
            'Y' => 42.25,
            'AreaWidth' => 800.0,
            'AreaHeight' => 600.0,
            'Down' => 1,
            'Up' => 0,
            'Count' => 2,
            'Modifiers' => Modifiers::Ctrl | Modifiers::Shift,
            'Held1To64' => 3,
        ]);

        $event = AreaMouseEvent::fromCData($raw);

        $this->assertSame(15.5, $event->x);
        $this->assertSame(42.25, $event->y);
        $this->assertSame(800.0, $event->areaWidth);
        $this->assertSame(600.0, $event->areaHeight);
        $this->assertSame(1, $event->down);
        $this->assertSame(0, $event->up);
        $this->assertSame(2, $event->count);
        $this->assertSame(Modifiers::Ctrl | Modifiers::Shift, $event->modifiers);
        $this->assertSame(3, $event->held);
        $this->assertTrue($event->hasModifier(Modifiers::Ctrl));
        $this->assertFalse($event->hasModifier(Modifiers::Alt));
    }

    public function testAreaDrawParamsFromCDataMapsEveryField(): void
    {
        $raw = self::cStruct('uiAreaDrawParams', [
            'AreaWidth' => 640.0,
            'AreaHeight' => 480.0,
            'ClipX' => 10.0,
            'ClipY' => 20.0,
            'ClipWidth' => 300.0,
            'ClipHeight' => 200.0,
        ]);

        $params = AreaDrawParams::fromCData($raw);

        $this->assertSame(640.0, $params->areaWidth);
        $this->assertSame(480.0, $params->areaHeight);
        $this->assertSame(10.0, $params->clipX);
        $this->assertSame(20.0, $params->clipY);
        $this->assertSame(300.0, $params->clipWidth);
        $this->assertSame(200.0, $params->clipHeight);
    }

    public function testAreaTrampolinesDispatchAndInvalidateDrawContext(): void
    {
        $recorded = [
            'drawParams' => null,
            'drawContext' => null,
            'mouse' => null,
            'inMouseDownDuringDown' => null,
            'crossed' => null,
            'dragBroken' => 0,
            'key' => null,
            'scroll' => null,
        ];
        $inMouseDownProp = new \ReflectionProperty(Area::class, 'inMouseDown');
        $areaRef = null;

        $delegate = new class($recorded, $inMouseDownProp, $areaRef) extends AreaDelegate {
            /**
             * @param array<string, mixed> $recorded
             */
            public function __construct(
                private array &$recorded,
                private \ReflectionProperty $inMouseDownProp,
                private ?Area &$areaRef,
            ) {}

            public function draw(DrawContext $ctx, AreaDrawParams $p): void
            {
                $this->recorded['drawContext'] = $ctx;
                $this->recorded['drawParams'] = $p;
            }

            public function mouse(AreaMouseEvent $e): void
            {
                $this->recorded['mouse'] = $e;
                $this->recorded['inMouseDownDuringDown'] = $this->inMouseDownProp->getValue($this->areaRef);
            }

            public function mouseCrossed(bool $left): void
            {
                $this->recorded['crossed'] = $left;
            }

            public function dragBroken(): void
            {
                ++$this->recorded['dragBroken'];
            }

            public function key(AreaKeyEvent $e): bool
            {
                $this->recorded['key'] = $e;
                return true;
            }

            public function scroll(AreaScrollEvent $e): void
            {
                $this->recorded['scroll'] = $e;
            }
        };

        $before = \count(Control::retainedCallbacks());
        $area = new Area($delegate);
        $areaRef = $area;
        $trampolines = \array_slice(Control::retainedCallbacks(), $before);
        $this->assertCount(6, $trampolines);
        [$drawCb, $mouseCb, $crossedCb, $dragBrokenCb, $keyCb, $scrollCb] = $trampolines;

        // Draw trampoline: marshals params, creates DrawContext, then invalidates it.
        $dummy = Ffi::new('int');
        $drawParams = self::cStruct('uiAreaDrawParams', [
            'Context' => Ffi::get()->cast('uiDrawContext *', \FFI::addr($dummy)),
            'AreaWidth' => 320.0,
            'AreaHeight' => 240.0,
            'ClipX' => 5.0,
            'ClipY' => 6.0,
            'ClipWidth' => 100.0,
            'ClipHeight' => 80.0,
        ]);
        $drawCb(null, null, $drawParams);

        $this->assertInstanceOf(AreaDrawParams::class, $recorded['drawParams']);
        $this->assertSame(320.0, $recorded['drawParams']->areaWidth);
        $this->assertInstanceOf(DrawContext::class, $recorded['drawContext']);
        try {
            $recorded['drawContext']->save();
            $this->fail('DrawContext must be invalidated after the draw trampoline returns.');
        } catch (\LogicException) {
            $this->addToAssertionCount(1);
        }

        // Mouse trampoline: toggles inMouseDown during down event and restores afterward.
        $mouseEvent = self::cStruct('uiAreaMouseEvent', [
            'X' => 25.0,
            'Y' => 50.0,
            'Down' => 1,
        ]);
        $mouseCb(null, null, $mouseEvent);
        $this->assertInstanceOf(AreaMouseEvent::class, $recorded['mouse']);
        $this->assertSame(25.0, $recorded['mouse']->x);
        $this->assertTrue($recorded['inMouseDownDuringDown']);
        $this->assertFalse($inMouseDownProp->getValue($area));

        // MouseCrossed, DragBroken, KeyEvent, MouseScrolled trampolines.
        $crossedCb(null, null, 1);
        $this->assertTrue($recorded['crossed']);

        $dragBrokenCb(null, null);
        $this->assertSame(1, $recorded['dragBroken']);

        $keyEvent = self::cStruct('uiAreaKeyEvent', ['Key' => 'z']);
        $this->assertSame(1, $keyCb(null, null, $keyEvent));
        $this->assertInstanceOf(AreaKeyEvent::class, $recorded['key']);
        $this->assertSame('z', $recorded['key']->char());

        $scrollEvent = self::cStruct('uiAreaMouseScrollEvent', ['DeltaY' => -3.0]);
        $scrollCb(null, null, $scrollEvent);
        $this->assertInstanceOf(AreaScrollEvent::class, $recorded['scroll']);
        $this->assertSame(-3.0, $recorded['scroll']->deltaY);
    }

    public function testAreaTrampolinesGuardMarshallingAndDelegateExceptions(): void
    {
        $delegate = new class extends AreaDelegate {
            public ?DrawContext $capturedCtx = null;

            public function draw(DrawContext $ctx, AreaDrawParams $p): void
            {
                $this->capturedCtx = $ctx;
                throw new \RuntimeException('draw boom');
            }

            public function mouse(AreaMouseEvent $e): void
            {
                throw new \RuntimeException('mouse boom');
            }

            public function key(AreaKeyEvent $e): bool
            {
                throw new \RuntimeException('key boom');
            }
        };

        $before = \count(Control::retainedCallbacks());
        $area = new Area($delegate);
        [$drawCb, $mouseCb, , , $keyCb] = \array_slice(Control::retainedCallbacks(), $before);
        $inMouseDownProp = new \ReflectionProperty(Area::class, 'inMouseDown');

        if (! \in_array('libui.swallow', \stream_get_filters(), true)) {
            \stream_filter_register('libui.swallow', SwallowFilter::class);
        }
        $filter = \stream_filter_append(\STDERR, 'libui.swallow', \STREAM_FILTER_WRITE);

        try {
            // Null Context / malformed marshalling must be caught by self::guard(), never escape to C.
            $emptyDrawParams = self::cStruct('uiAreaDrawParams');
            $drawCb(null, null, $emptyDrawParams);
            $mouseCb(null, null, null);

            // Delegate throwing inside draw must still invalidate DrawContext.
            $dummy = Ffi::new('int');
            $drawParams = self::cStruct('uiAreaDrawParams', [
                'Context' => Ffi::get()->cast('uiDrawContext *', \FFI::addr($dummy)),
            ]);
            $drawCb(null, null, $drawParams);

            // Delegate throwing inside mouse-down must still restore inMouseDown to false.
            $mouseEvent = self::cStruct('uiAreaMouseEvent', ['Down' => 1]);
            $mouseCb(null, null, $mouseEvent);

            // Delegate throwing inside key must return 0.
            $keyEvent = self::cStruct('uiAreaKeyEvent');
            $keyResult = $keyCb(null, null, $keyEvent);
        } finally {
            if ($filter !== false) {
                \stream_filter_remove($filter);
            }
        }

        $this->assertFalse($inMouseDownProp->getValue($area));
        $this->assertSame(0, $keyResult);
        $this->assertInstanceOf(DrawContext::class, $delegate->capturedCtx);
        $this->expectException(\LogicException::class);
        $delegate->capturedCtx->save();
    }
}
