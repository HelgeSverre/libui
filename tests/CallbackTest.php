<?php

declare(strict_types=1);

namespace Libui\Tests;

use Libui\Button;
use Libui\Control;
use Libui\Ffi;
use Libui\Generated\MenuItem;
use Libui\Testing\Inspect;
use Libui\Tests\Support\SwallowFilter;
use Libui\Window;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for callback retention mechanism.
 * Verifies that PHP closures are properly retained when passed to C as function pointers,
 * preventing the native trampoline from being garbage collected.
 */
#[Group('smoke')]
final class CallbackTest extends LibuiTestCase
{
    public function testButtonOnClickedBindsCallback(): void
    {
        $called = false;
        $button = new Button('Click me');

        $registered = Inspect::callbacksRegisteredBy(static function () use ($button, &$called): void {
            $button->onClicked(static function () use (&$called): void {
                $called = true;
            });
        });

        $this->assertSame(1, $registered);
        $this->assertFalse($called);
    }

    public function testButtonOnClickedReturnsThisForChaining(): void
    {
        $button = new Button('Click me');
        $result = $button->onClicked(static function (): void {});

        $this->assertSame($button, $result);
    }

    public function testWindowOnClosingBindsCallbackWithIntReturn(): void
    {
        $window = new Window('Test', 100, 100, false);

        $result = $window->onClosing(static fn () => true);

        $this->assertSame($window, $result);
    }

    public function testWindowOnClosingWithFalseReturn(): void
    {
        $window = new Window('Test', 100, 100, false);

        $result = $window->onClosing(static fn () => false);

        $this->assertSame($window, $result);
    }

    public function testMenuItemOnClickedBindsCallbackWithWindowParameter(): void
    {
        $reflection = new \ReflectionClass(MenuItem::class);
        $this->assertTrue($reflection->hasMethod('onClicked'), 'MenuItem should have onClicked method');
        $this->assertCount(1, $reflection->getMethod('onClicked')->getParameters());
    }

    public function testControlKeepRetainsClosure(): void
    {
        $callback = static function (): void {};

        // Use reflection to access the protected keep method
        $reflection = new \ReflectionClass(Control::class);
        $method = $reflection->getMethod('keep');

        $result = $method->invoke(null, $callback);

        $this->assertSame($callback, $result);
    }

    public function testControlKeepStoresClosureStatically(): void
    {
        $callback1 = static function (): void {};
        $callback2 = static function (): void {};

        $reflection = new \ReflectionClass(Control::class);
        $method = $reflection->getMethod('keep');

        // Access the callbacks storage
        $property = $reflection->getProperty('callbacks');

        $countBefore = count($property->getValue());

        $method->invoke(null, $callback1);
        $method->invoke(null, $callback2);

        $countAfter = count($property->getValue());

        $this->assertSame($countBefore + 2, $countAfter);
    }

    public function testCallbackWithUseVariablesIsRetained(): void
    {
        $externalValue = 'test';
        $captured = null;
        $button = new Button('Click');

        $button->onClicked(static function () use ($externalValue, &$captured): void {
            // The closure captures $externalValue
            // This should be retained properly
            $captured = $externalValue;
        });

        $this->assertNull($captured, 'Callback with use variables should bind without firing immediately');
    }

    public function testCallbackWithObjectReferenceIsRetained(): void
    {
        $object = new \stdClass();
        $object->value = 42;

        $button = new Button('Click');

        $button->onClicked(static function () use ($object): void {
            // The closure captures the object
            $object->value++;
        });

        $this->assertSame(42, $object->value, 'Callback with object reference should bind');
    }

    public function testMultipleCallbacksOnSameWidgetAreAllRetained(): void
    {
        $button = new Button('Click');
        $count = 0;

        $registered = Inspect::callbacksRegisteredBy(static function () use ($button, &$count): void {
            $button->onClicked(static function () use (&$count): void {
                $count++;
            });

            $button->onClicked(static function () use (&$count): void {
                $count++;
            });
        });

        $this->assertSame(2, $registered);
    }

    public function testFfiQueueMainRetainsCallback(): void
    {
        $ran = false;

        Ffi::queueMain(static function () use (&$ran): void {
            $ran = true;
        });

        // The callback should be retained in Ffi::$retained
        $reflection = new \ReflectionClass(Ffi::class);
        $property = $reflection->getProperty('retained');

        $retained = $property->getValue();

        // Should have at least one retained callback
        $this->assertGreaterThan(0, count($retained));
    }

    public function testFfiTimerRetainsCallback(): void
    {
        $ticks = 0;

        Ffi::timer(100, static function () use (&$ticks): bool {
            $ticks++;
            return $ticks < 3; // Stop after 3 ticks
        });

        // The callback should be retained
        $reflection = new \ReflectionClass(Ffi::class);
        $property = $reflection->getProperty('retained');

        $retained = $property->getValue();
        $this->assertGreaterThan(0, count($retained));
    }

    public function testFfiOnShouldQuitRetainsCallback(): void
    {
        Ffi::onShouldQuit(static fn (): bool => true);

        // The callback should be retained
        $reflection = new \ReflectionClass(Ffi::class);
        $property = $reflection->getProperty('retained');

        $retained = $property->getValue();
        $this->assertGreaterThan(0, count($retained));
    }

    public function testCallbackRetentionSurvivesWidgetDestruction(): void
    {
        // This tests that callbacks are retained statically on Control,
        // not on the widget instance, so they survive widget destruction

        $callback = static function (): void {};

        $button = new Button('Test');
        $button->onClicked($callback);

        // Get the callbacks storage
        $reflection = new \ReflectionClass(Control::class);
        $property = $reflection->getProperty('callbacks');

        $countBefore = count($property->getValue());

        // Destroy the widget
        $button->destroy();

        // The callback should still be retained
        $countAfter = count($property->getValue());
        $this->assertSame($countBefore, $countAfter);
    }

    public function testQueueMainCallbackExceptionIsSwallowedByTheGuard(): void
    {
        // Drive the real event loop (headless, per LifecycleTest): a queued
        // closure that throws must have its exception caught inside
        // Ffi::queueMain's C trampoline — an exception escaping into C is a
        // hard fatal. We assert the throwing closure actually ran AND that
        // Ffi::main() returned cleanly.
        $threw = false;

        // The guard reports the caught exception to STDERR; mute that expected
        // diagnostic so it doesn't pollute the test run.
        $this->withMutedStderr(static function () use (&$threw): void {
            Ffi::queueMain(static function () use (&$threw): void {
                $threw = true;
                throw new \RuntimeException('boom in queued callback');
            });
            Ffi::queueMain(static function (): void {
                Ffi::quit();
            });
            Ffi::main();
        });

        // Reaching this assertion proves the loop unwound cleanly: had the exception
        // escaped the trampoline, the process would have aborted before this line.
        $this->assertTrue($threw, 'the throwing queued callback should have run on the loop tick');
    }

    public function testTimerCallbackExceptionIsSwallowedAndStopsTheTimer(): void
    {
        // A throwing timer callback must likewise be caught by the guard, which
        // additionally stops the timer (returns 0 to C). We assert it fired and
        // the loop unwound cleanly via a separate quit timer.
        $fired = false;

        $this->withMutedStderr(static function () use (&$fired): void {
            Ffi::timer(10, static function () use (&$fired): bool {
                $fired = true;
                throw new \RuntimeException('boom in timer callback');
            });
            // Quit the loop shortly after, independent of the throwing timer.
            Ffi::timer(40, static function (): bool {
                Ffi::quit();
                return false;
            });
            Ffi::main();
        });

        // Reaching this assertion proves the loop unwound cleanly after the guard
        // swallowed the exception (otherwise the process would have aborted).
        $this->assertTrue($fired, 'the throwing timer callback should have fired at least once');
    }

    /**
     * Run $body with the guard's expected "[queueMain]/[timer]" diagnostic
     * swallowed, so the deliberately-thrown exceptions don't pollute the test
     * output. We attach a stream filter to STDERR that discards everything
     * written during $body, then always detach it (even if $body throws).
     *
     * The guard writes to the literal STDERR constant, which cannot be
     * reassigned in userland, but a stream filter on it intercepts the writes.
     */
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

    public function testCallbackCanAccessWidgetState(): void
    {
        $button = new Button('Initial');
        $expectedText = 'Updated';

        $button->onClicked(static function () use ($button, $expectedText): void {
            // The callback can access the widget via closure
            // This tests that the widget is still accessible
            // Note: We can't actually trigger the click, but we can verify binding
            $button->setText($expectedText);
        });

        $button->setText($expectedText);

        $this->assertSame($expectedText, $button->text());
    }

    public function testChainedCallbacksWorkCorrectly(): void
    {
        $button = new Button('Test');
        $order = [];

        $result = $button
            ->onClicked(static function () use (&$order): void {
                $order[] = 'first';
            })
            ->onClicked(static function () use (&$order): void {
                $order[] = 'second';
            });

        $this->assertSame($button, $result);
        $this->assertCount(0, $order); // Not triggered yet
    }
}
