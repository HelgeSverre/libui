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

/**
 * Tests for the App facade class.
 * Tests application lifecycle, window management, and quit handling.
 */
#[Group('smoke')]
final class AppTest extends LibuiTestCase
{
    public function testAppNewReturnsDistinctInstances(): void
    {
        $app1 = App::new();
        $app2 = App::new();

        $this->assertInstanceOf(App::class, $app1);
        $this->assertNotSame($app1, $app2);
    }

    public function testAppWindowIsFluentAndAcceptsMultipleWindows(): void
    {
        $app = App::new();
        $window1 = new Window('Window 1', 100, 100, false);
        $window2 = new Window('Window 2', 100, 100, false);

        $this->assertSame($app, $app->window($window1)->window($window2));
    }

    public function testAppRejectsDuplicateWindows(): void
    {
        $app = App::new();
        $window = new Window('Only once', 100, 100, false);
        $app->window($window);

        $this->expectException(\LogicException::class);
        $app->window($window);
    }

    public function testAppRejectsDestroyedWindow(): void
    {
        $app = App::new();
        $window = new Window('Destroyed', 100, 100, false);
        $window->destroy();

        $this->expectException(\LogicException::class);
        $app->window($window);
    }

    public function testAppRequiresAWindowBeforeRunWithoutUninitingSession(): void
    {
        try {
            App::new()->run();
            $this->fail('Expected LogicException when running App with no windows.');
        } catch (\LogicException) {
            $this->assertTrue(Ffi::isInitialized());
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAppRunInstallsOnShouldQuitHandlerAndRespectsAllowAndVeto(): void
    {
        $allowQuit = false;
        $calls = 0;
        $vetoReturn = null;
        $allowReturn = null;

        $window = new Window('ShouldQuit', 100, 100, false);
        $app = App::new()
            ->window($window)
            ->onShouldQuit(static function () use (&$allowQuit, &$calls): bool {
                ++$calls;
                return $allowQuit;
            });

        $retainedProp = new \ReflectionProperty(Ffi::class, 'retained');

        Ffi::queueMain(static function () use ($retainedProp, &$allowQuit, &$vetoReturn, &$allowReturn): void {
            /** @var list<callable> $retained */
            $retained = $retainedProp->getValue();
            // App::run() registers Ffi::onShouldQuit() after this queueMain() call, so it is the newest retained trampoline.
            $trampoline = $retained[\count($retained) - 1];

            $allowQuit = false;
            $vetoReturn = $trampoline(null);

            $allowQuit = true;
            $allowReturn = $trampoline(null);

            Ffi::quit();
        });

        $app->run();

        $this->assertSame(2, $calls);
        $this->assertSame(0, $vetoReturn);
        $this->assertSame(1, $allowReturn);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testPrimaryWindowCloseQuitsAppWhileSecondaryCloseDoesNot(): void
    {
        $primary = new Window('Primary', 100, 100, false);
        $secondary = new Window('Secondary', 100, 100, false);

        $primaryClosed = 0;
        $secondaryClosed = 0;
        $primary->onClose(static function () use (&$primaryClosed): void {
            ++$primaryClosed;
        });
        $secondary->onClose(static function () use (&$secondaryClosed): void {
            ++$secondaryClosed;
        });

        $secondaryRet = null;
        $primaryRet = null;
        $secondaryDestroyedAfterClose = false;
        $primaryAliveAfterSecondaryClose = false;
        $runningAfterSecondaryClose = false;

        $secondaryHandle = $secondary->asControl();
        $primaryHandle = $primary->asControl();

        Ffi::queueMain(static function () use (
            $primary,
            $secondary,
            $secondaryHandle,
            $primaryHandle,
            &$secondaryRet,
            &$primaryRet,
            &$secondaryDestroyedAfterClose,
            &$primaryAliveAfterSecondaryClose,
            &$runningAfterSecondaryClose,
        ): void {
            $callbacks = Control::retainedCallbacks();
            $secondaryTrampoline = $callbacks[\count($callbacks) - 1];
            $primaryTrampoline = $callbacks[\count($callbacks) - 2];

            // Closing the secondary window marks it destroyed without quitting the loop.
            $secondaryRet = $secondaryTrampoline(null, null);
            if ($secondaryRet !== 0) {
                Ffi::get()->uiControlDestroy($secondaryHandle);
            }
            $secondaryDestroyedAfterClose = $secondary->isDestroyed();
            $primaryAliveAfterSecondaryClose = ! $primary->isDestroyed();
            $runningAfterSecondaryClose = Ffi::isMainRunning();

            // Closing the primary window quits the app.
            $primaryRet = $primaryTrampoline(null, null);
            if ($primaryRet !== 0) {
                Ffi::get()->uiControlDestroy($primaryHandle);
            }
        });

        App::new()->window($primary)->window($secondary)->run();

        $this->assertSame(1, $secondaryRet);
        $this->assertSame(1, $primaryRet);
        $this->assertTrue($secondaryDestroyedAfterClose);
        $this->assertTrue($primaryAliveAfterSecondaryClose);
        $this->assertTrue($runningAfterSecondaryClose);
        $this->assertSame(1, $secondaryClosed);
        $this->assertSame(1, $primaryClosed);
        $this->assertTrue($primary->isDestroyed());
        $this->assertTrue($secondary->isDestroyed());
    }

    /**
     * Drive the full App lifecycle in a child process so the blocking event
     * loop never freezes the test runner.
     */
    public function testAppFullLifecycleInSubprocess(): void
    {
        $autoloadPath = __DIR__ . '/../vendor/autoload.php';
        $script = <<<PHP
            <?php
            require '{$autoloadPath}';

            use Libui\App;
            use Libui\Button;
            use Libui\Ffi;
            use Libui\Window;

            Ffi::init();

            \$app = App::new();
            \$window = new Window('Test', 100, 100, false);
            \$button = new Button('Quit');

            \$window->setChild(\$button);
            \$app->window(\$window);

            Ffi::queueMain(static function (): void {
                Ffi::quit();
            });

            \$app->run();

            fwrite(STDOUT, "LIBUI_LIFECYCLE_OK\\n");
            exit(0);
            PHP;

        $scriptPath = sys_get_temp_dir() . '/libui_app_test_' . uniqid() . '.php';
        file_put_contents($scriptPath, $script);

        try {
            $descriptors = [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ];

            $cmd = escapeshellarg(\PHP_BINARY) . ' ' . escapeshellarg($scriptPath);
            $process = proc_open($cmd, $descriptors, $pipes);

            $this->assertIsResource($process, 'the child PHP process should launch');

            fclose($pipes[0]);
            $stdout = (string) stream_get_contents($pipes[1]);
            $stderr = (string) stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);

            $exitCode = proc_close($process);

            $this->assertSame(
                0,
                $exitCode,
                "App lifecycle child should exit 0. stderr was:\n{$stderr}",
            );
            $this->assertStringContainsString(
                'LIBUI_LIFECYCLE_OK',
                $stdout,
                'the child should run App::run() to completion and print its sentinel',
            );
            $this->assertDoesNotMatchRegularExpression(
                '/abort|leak|Assertion|Fatal error|uncaught/i',
                $stderr,
                "child stderr should be free of abort/leak/fatal diagnostics. stderr was:\n{$stderr}",
            );
        } finally {
            @unlink($scriptPath);
        }
    }
}
