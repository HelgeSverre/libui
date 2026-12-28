<?php

declare(strict_types=1);

namespace Libui\Tests;

use Libui\App;
use Libui\Control;
use Libui\Ffi;
use Libui\Window;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

#[Group('integration')]
final class WindowLifecycleTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testNativeCloseAllowsDestroyInAfterCloseCleanup(): void
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            $this->markTestSkipped('Uses a native Windows close message.');
        }

        Ffi::init();
        $window = new Window('Native closing test', 100, 100);
        $user32 = \FFI::cdef(
            'int PostMessageW(uintptr_t hwnd, unsigned int message, uintptr_t wparam, intptr_t lparam);',
            'user32.dll',
        );
        Ffi::timer(10, static function () use ($user32, $window): bool {
            $hwnd = Ffi::get()->uiControlHandle($window->asControl());
            // @phpstan-ignore-next-line dynamic Windows API call on a local FFI handle
            $user32->PostMessageW($hwnd, 0x0010, 0, 0); // WM_CLOSE
            return false;
        });

        $window->run(static function () use ($window): void {
            $window->destroy();
        });

        $this->assertTrue($window->isDestroyed());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testWindowRunDestroysControlsWhenQuitWithoutClosing(): void
    {
        Ffi::init();
        $window = new Window('Lifecycle test', 100, 100);
        Ffi::timer(10, static function (): bool {
            Ffi::quit();
            return false;
        });

        $cleanup = 0;
        $window->onClose(static function () use (&$cleanup): void {
            ++$cleanup;
        });
        $destroyedBeforeCleanup = false;
        $window->run(static function () use ($window, &$destroyedBeforeCleanup): void {
            $destroyedBeforeCleanup = $window->isDestroyed();
        });

        $this->assertTrue($destroyedBeforeCleanup);
        $this->assertSame(1, $cleanup);
        $window->destroy(); // Must be safe after run() has already freed it.
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAppRunDestroysAllWindowsWhenQuitWithoutClosing(): void
    {
        Ffi::init();
        $first = new Window('First', 100, 100);
        $second = new Window('Second', 100, 100);
        Ffi::timer(10, static function (): bool {
            Ffi::quit();
            return false;
        });

        $cleanup = 0;
        $first->onClose(static function () use (&$cleanup): void {
            ++$cleanup;
        });
        $second->onClose(static function () use (&$cleanup): void {
            ++$cleanup;
        });
        App::new()->window($first)->window($second)->run();

        $this->assertTrue($first->isDestroyed());
        $this->assertTrue($second->isDestroyed());
        $this->assertSame(2, $cleanup);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAppRunsWindowCleanupBeforeNativeRecursiveDestruction(): void
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            $this->markTestSkipped('Uses a native Windows close message.');
        }
        Ffi::init();
        $window = new Window('App native close', 100, 100);
        $child = new \Libui\Button('child');
        $window->setChild($child);
        $cleanup = 0;
        $window->onClose(static function () use (&$cleanup, $child): void {
            if ($child->text() === 'child') {
                ++$cleanup;
            }
        });
        $user32 = \FFI::cdef(
            'int PostMessageW(uintptr_t hwnd, unsigned int message, uintptr_t wparam, intptr_t lparam);',
            'user32.dll',
        );
        Ffi::timer(10, static function () use ($window, $user32): bool {
            $hwnd = Ffi::get()->uiControlHandle($window->asControl());
            // @phpstan-ignore-next-line dynamic Windows API call on a local FFI handle
            $user32->PostMessageW($hwnd, 0x0010, 0, 0);
            return false;
        });
        App::new()->window($window)->run();
        $this->assertSame(1, $cleanup);
        $this->assertTrue($child->isDestroyed());
        $child->destroy();
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testWindowRunRespectsUserOnClosingVeto(): void
    {
        Ffi::init();
        $window = new Window('Veto test', 100, 100);
        $closingCalls = 0;
        $receivedWindow = null;
        $window->onClosing(static function (Window $win) use (&$closingCalls, &$receivedWindow): bool|int {
            ++$closingCalls;
            $receivedWindow = $win;
            return $closingCalls === 1 ? false : 0;
        });

        $cleanupCalls = 0;
        $window->onClose(static function () use (&$cleanupCalls): void {
            ++$cleanupCalls;
        });

        $firstReturn = null;
        $secondReturn = null;
        $destroyedAfterVeto = null;
        $cleanupAfterVeto = null;
        $runningAfterVeto = null;

        Ffi::queueMain(static function () use ($window, &$firstReturn, &$secondReturn, &$destroyedAfterVeto, &$cleanupAfterVeto, &$runningAfterVeto, &$cleanupCalls): void {
            $callbacks = Control::retainedCallbacks();
            $trampoline = $callbacks[\count($callbacks) - 1];

            $firstReturn = $trampoline(null, null);
            $secondReturn = $trampoline(null, null);
            $destroyedAfterVeto = $window->isDestroyed();
            $cleanupAfterVeto = $cleanupCalls;
            $runningAfterVeto = Ffi::isMainRunning();

            Ffi::quit();
        });

        $window->run();

        $this->assertSame(2, $closingCalls);
        $this->assertSame($window, $receivedWindow);
        $this->assertSame(0, $firstReturn);
        $this->assertSame(0, $secondReturn);
        $this->assertFalse($destroyedAfterVeto);
        $this->assertSame(0, $cleanupAfterVeto);
        $this->assertTrue($runningAfterVeto);
        $this->assertSame(1, $cleanupCalls);
        $this->assertTrue($window->isDestroyed());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testWindowRunRespectsUserOnClosingVetoThenAllowViaNativeClose(): void
    {
        if (PHP_OS_FAMILY !== 'Darwin' && PHP_OS_FAMILY !== 'Windows') {
            $this->markTestSkipped('Uses a native Darwin/Windows window close message.');
        }

        Ffi::init();
        $window = new Window('Veto then allow', 100, 100);
        $closingCalls = 0;
        $window->onClosing(static function () use (&$closingCalls): bool {
            ++$closingCalls;
            return $closingCalls >= 2;
        });

        $cleanupCalls = 0;
        $window->onClose(static function () use (&$cleanupCalls): void {
            ++$cleanupCalls;
        });

        Ffi::timer(20, static function () use ($window, &$closingCalls): bool {
            self::triggerNativeClose($window);
            return $closingCalls < 2;
        });

        $window->run();

        $this->assertSame(2, $closingCalls);
        $this->assertSame(1, $cleanupCalls);
        $this->assertTrue($window->isDestroyed());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAppRunRespectsUserOnClosingVeto(): void
    {
        Ffi::init();
        $primary = new Window('Primary', 100, 100);
        $secondary = new Window('Secondary', 100, 100);

        $primaryCalls = 0;
        $secondaryCalls = 0;
        $primary->onClosing(static function () use (&$primaryCalls): bool {
            ++$primaryCalls;
            return false;
        });
        $secondary->onClosing(static function () use (&$secondaryCalls): int {
            ++$secondaryCalls;
            return 0;
        });

        $primaryCleanup = 0;
        $secondaryCleanup = 0;
        $primary->onClose(static function () use (&$primaryCleanup): void {
            ++$primaryCleanup;
        });
        $secondary->onClose(static function () use (&$secondaryCleanup): void {
            ++$secondaryCleanup;
        });

        $primaryReturn = null;
        $secondaryReturn = null;
        $primaryAliveAfterVeto = false;
        $secondaryAliveAfterVeto = false;
        $cleanupsAfterVeto = -1;

        Ffi::queueMain(static function () use (
            $primary,
            $secondary,
            &$primaryReturn,
            &$secondaryReturn,
            &$primaryAliveAfterVeto,
            &$secondaryAliveAfterVeto,
            &$cleanupsAfterVeto,
            &$primaryCleanup,
            &$secondaryCleanup,
        ): void {
            $callbacks = Control::retainedCallbacks();
            $secondaryTrampoline = $callbacks[\count($callbacks) - 1];
            $primaryTrampoline = $callbacks[\count($callbacks) - 2];

            $primaryReturn = $primaryTrampoline(null, null);
            $secondaryReturn = $secondaryTrampoline(null, null);
            $primaryAliveAfterVeto = ! $primary->isDestroyed();
            $secondaryAliveAfterVeto = ! $secondary->isDestroyed();
            $cleanupsAfterVeto = $primaryCleanup + $secondaryCleanup;

            Ffi::quit();
        });

        App::new()->window($primary)->window($secondary)->run();

        $this->assertSame(1, $primaryCalls);
        $this->assertSame(1, $secondaryCalls);
        $this->assertSame(0, $primaryReturn);
        $this->assertSame(0, $secondaryReturn);
        $this->assertTrue($primaryAliveAfterVeto);
        $this->assertTrue($secondaryAliveAfterVeto);
        $this->assertSame(0, $cleanupsAfterVeto);
        $this->assertSame(1, $primaryCleanup);
        $this->assertSame(1, $secondaryCleanup);
        $this->assertTrue($primary->isDestroyed());
        $this->assertTrue($secondary->isDestroyed());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAppRunRespectsUserOnClosingVetoThenAllowViaNativeClose(): void
    {
        if (PHP_OS_FAMILY !== 'Darwin' && PHP_OS_FAMILY !== 'Windows') {
            $this->markTestSkipped('Uses a native Darwin/Windows window close message.');
        }

        Ffi::init();
        $primary = new Window('Primary allow', 100, 100);
        $secondary = new Window('Secondary allow', 100, 100);

        $primaryCalls = 0;
        $secondaryCalls = 0;
        $primary->onClosing(static function () use (&$primaryCalls): bool {
            ++$primaryCalls;
            return $primaryCalls >= 2;
        });
        $secondary->onClosing(static function () use (&$secondaryCalls): bool {
            ++$secondaryCalls;
            return true;
        });

        $primaryCleanup = 0;
        $secondaryCleanup = 0;
        $primary->onClose(static function () use (&$primaryCleanup): void {
            ++$primaryCleanup;
        });
        $secondary->onClose(static function () use (&$secondaryCleanup): void {
            ++$secondaryCleanup;
        });

        $step = 0;
        Ffi::timer(20, static function () use ($primary, $secondary, &$step): bool {
            ++$step;
            if ($step === 1) {
                self::triggerNativeClose($secondary);
                return true;
            }
            if ($step === 2 || $step === 3) {
                self::triggerNativeClose($primary);
            }
            return $step < 3;
        });

        App::new()->window($primary)->window($secondary)->run();

        $this->assertSame(1, $secondaryCalls);
        $this->assertSame(2, $primaryCalls);
        $this->assertSame(1, $secondaryCleanup);
        $this->assertSame(1, $primaryCleanup);
        $this->assertTrue($secondary->isDestroyed());
        $this->assertTrue($primary->isDestroyed());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testWindowRunPreconditionFailureOnDestroyedWindowDoesNotUninitSession(): void
    {
        Ffi::init();
        $destroyed = new Window('Destroyed', 100, 100);
        $alive = new Window('Alive', 100, 100);
        $destroyed->destroy();

        try {
            $destroyed->run();
            $this->fail('Expected LogicException when running a destroyed window.');
        } catch (\LogicException) {
            $this->assertTrue(Ffi::isInitialized(), 'Precondition failure must not tear down the active session.');
            $this->assertFalse($alive->isDestroyed());
            $this->assertSame('Alive', $alive->title());
        } finally {
            Ffi::uninit();
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testWindowRunRecursiveCallThrowsWithoutUninitingSession(): void
    {
        Ffi::init();
        $first = new Window('First', 100, 100);
        $second = new Window('Second', 100, 100);
        $recursiveException = null;
        $stillRunningAfterFailure = false;

        Ffi::queueMain(static function () use ($second, &$recursiveException, &$stillRunningAfterFailure): void {
            try {
                $second->run();
            } catch (\LogicException $e) {
                $recursiveException = $e;
            }
            $stillRunningAfterFailure = Ffi::isMainRunning() && Ffi::isInitialized();
            Ffi::quit();
        });

        $first->run();

        $this->assertInstanceOf(\LogicException::class, $recursiveException);
        $this->assertTrue($stillRunningAfterFailure);
        $this->assertFalse(Ffi::isInitialized());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAppRunPreconditionFailureOnDestroyedWindowDoesNotUninitSession(): void
    {
        Ffi::init();
        $window = new Window('Will destroy', 100, 100);
        $other = new Window('Still alive', 100, 100);
        $app = App::new()->window($window);
        $window->destroy();

        try {
            $app->run();
            $this->fail('Expected LogicException when running App with a destroyed window.');
        } catch (\LogicException) {
            $this->assertTrue(Ffi::isInitialized(), 'App::run() precondition failure must not tear down the session.');
            $this->assertFalse($other->isDestroyed());
            $this->assertSame('Still alive', $other->title());
        } finally {
            Ffi::uninit();
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAppRunRecursiveCallThrowsWithoutUninitingSession(): void
    {
        Ffi::init();
        $first = new Window('First', 100, 100);
        $second = new Window('Second', 100, 100);
        $recursiveException = null;
        $stillRunningAfterFailure = false;

        Ffi::queueMain(static function () use ($second, &$recursiveException, &$stillRunningAfterFailure): void {
            try {
                App::new()->window($second)->run();
            } catch (\LogicException $e) {
                $recursiveException = $e;
            }
            $stillRunningAfterFailure = Ffi::isMainRunning() && Ffi::isInitialized();
            Ffi::quit();
        });

        App::new()->window($first)->run();

        $this->assertInstanceOf(\LogicException::class, $recursiveException);
        $this->assertTrue($stillRunningAfterFailure);
        $this->assertFalse(Ffi::isInitialized());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testWindowRunHandlesSelfDestroyInsideOnClosingCallback(): void
    {
        Ffi::init();
        $window = new Window('Self destroy', 100, 100);
        $onCloseCount = 0;
        $trampolineReturn = null;

        $window->onClosing(static function (Window $w): bool {
            $w->destroy();
            return true;
        });
        $window->onClose(static function () use (&$onCloseCount): void {
            ++$onCloseCount;
        });

        Ffi::queueMain(static function () use (&$trampolineReturn): void {
            $callbacks = Control::retainedCallbacks();
            $trampoline = $callbacks[\count($callbacks) - 1];
            $trampolineReturn = $trampoline(null, null);
        });

        $afterCloseRan = false;
        $window->run(static function () use (&$afterCloseRan): void {
            $afterCloseRan = true;
        });

        // Must return 0 to C so libui does not double-destroy an already-destroyed window.
        $this->assertSame(0, $trampolineReturn);
        $this->assertSame(1, $onCloseCount);
        $this->assertTrue($afterCloseRan);
        $this->assertTrue($window->isDestroyed());
        $this->assertFalse(Ffi::isInitialized());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testWindowRunStillUninitsWhenAfterCloseThrows(): void
    {
        Ffi::init();
        $window = new Window('AfterClose throws', 100, 100);
        Ffi::queueMain(Ffi::quit(...));

        $caught = null;
        try {
            $window->run(static function (): void {
                throw new \RuntimeException('afterClose failure');
            });
        } catch (\RuntimeException $e) {
            $caught = $e;
        }

        $this->assertInstanceOf(\RuntimeException::class, $caught);
        $this->assertSame('afterClose failure', $caught->getMessage());
        $this->assertTrue($window->isDestroyed());
        $this->assertFalse(Ffi::isInitialized(), 'Ffi::uninit() must still run when $afterClose throws.');
    }

    private static function triggerNativeClose(Window $window): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $user32 = \FFI::cdef(
                'int PostMessageW(uintptr_t hwnd, unsigned int message, uintptr_t wparam, intptr_t lparam);',
                'user32.dll',
            );
            $hwnd = Ffi::get()->uiControlHandle($window->asControl());
            // @phpstan-ignore-next-line dynamic Windows API call on a local FFI handle
            $user32->PostMessageW($hwnd, 0x0010, 0, 0);
            return;
        }

        $objc = \FFI::cdef(
            'void *sel_registerName(const char *str); void objc_msgSend(void *self, void *op, void *arg);',
            '/usr/lib/libobjc.A.dylib',
        );
        $nsWindow = $objc->cast('void *', Ffi::get()->uiControlHandle($window->asControl()));
        // @phpstan-ignore-next-line dynamic Objective-C runtime call on a local FFI handle
        $selector = $objc->sel_registerName('performClose:');
        // @phpstan-ignore-next-line dynamic Objective-C runtime call on a local FFI handle
        $objc->objc_msgSend($nsWindow, $selector, null);
    }
}
