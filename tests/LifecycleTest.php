<?php

declare(strict_types=1);

namespace Libui\Tests;

use Libui\Ffi;
use Libui\Loop;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * Exercise the async event-loop helpers headlessly (no window).
 *
 * libui's main loop still drains queued tasks and fires timers without any
 * window open, so each test runs the loop and lets the callback quit it once
 * its assertion condition is met.
 */
final class LifecycleTest extends LibuiTestCase
{
    public function testQueueMainRunsTheQueuedCallback(): void
    {
        $ran = false;

        Ffi::queueMain(static function () use (&$ran): void {
            $ran = true;
            Ffi::quit();
        });
        Ffi::main();

        $this->assertTrue($ran, 'the queued callback should have run on the loop tick');
    }

    public function testTimerFiresUntilItReturnsFalse(): void
    {
        $ticks = 0;

        Ffi::timer(10, static function () use (&$ticks): bool {
            if (++$ticks >= 3) {
                Ffi::quit();
                return false; // stop the timer
            }
            return true; // keep firing
        });
        Ffi::main();

        $this->assertGreaterThanOrEqual(3, $ticks);
    }

    public function testIsMainRunningAndLoopIsRunningInsideFfiMain(): void
    {
        $mainRunningInside = false;
        $loopRunningInside = false;

        $this->assertFalse(Ffi::isMainRunning());
        $this->assertFalse(Loop::isRunning());

        Ffi::queueMain(static function () use (&$mainRunningInside, &$loopRunningInside): void {
            $mainRunningInside = Ffi::isMainRunning();
            $loopRunningInside = Loop::isRunning();
            Ffi::quit();
        });
        Ffi::main();

        $this->assertTrue($mainRunningInside);
        $this->assertTrue($loopRunningInside);
        $this->assertFalse(Ffi::isMainRunning());
        $this->assertFalse(Loop::isRunning());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testUninitClearsLoopTimers(): void
    {
        Loop::delay(10_000, static fn (): null => null);

        $timersProp = new \ReflectionProperty(Loop::class, 'timers');
        $this->assertNotEmpty($timersProp->getValue());

        Ffi::uninit();

        $this->assertSame([], $timersProp->getValue());
    }
}
