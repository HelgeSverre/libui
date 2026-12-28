<?php

declare(strict_types=1);

namespace Libui;

/**
 * Application lifecycle for richer apps — multiple windows, a should-quit
 * handler, and one place that owns init / main loop / uninit:
 *
 *   App::new()
 *      ->window($main)
 *      ->onShouldQuit(fn () => $document->isSaved())
 *      ->run();
 *
 * For a single window with no app-level concerns, prefer {@see Window::run()}.
 */
final class App
{
    /** @var Window[] */
    private array $windows = [];

    /** @var (callable():bool)|null */
    private $shouldQuit = null;

    public static function new(): self
    {
        return new self();
    }

    /** Register a window to show when the app runs. The first one drives app lifetime. */
    public function window(Window $window): static
    {
        if ($window->isDestroyed()) {
            throw new \LogicException('A destroyed window cannot be registered.');
        }
        if (\in_array($window, $this->windows, true)) {
            throw new \LogicException('A window can only be registered once.');
        }
        $this->windows[] = $window;
        return $this;
    }

    /**
     * Install a should-quit handler. Return true to allow the app to quit, false
     * to keep it running (e.g. to prompt for unsaved changes).
     */
    public function onShouldQuit(callable $cb): static
    {
        $this->shouldQuit = $cb;
        return $this;
    }

    /** Show the registered windows, run the loop until quit, then uninit. */
    public function run(): void
    {
        if ($this->windows === []) {
            throw new \LogicException('Register at least one window before running the app.');
        }
        Ffi::assertInitialized();
        if (Ffi::isMainRunning()) {
            throw new \LogicException('The native main loop cannot be entered recursively.');
        }
        foreach ($this->windows as $window) {
            if ($window->isDestroyed()) {
                throw new \LogicException('Cannot run App with a destroyed window.');
            }
        }

        try {
            if ($this->shouldQuit !== null) {
                Ffi::onShouldQuit($this->shouldQuit);
            }

            // Track which windows libui has already destroyed (a close handler that
            // returns true triggers uiControlDestroy), so the post-loop sweep below
            // doesn't double-free them.
            $closed = [];
            foreach ($this->windows as $index => $window) {
                $closed[$index] = false;
                $userClosing = $window->closingHandler();
                $window->registerNativeOnClosing(static function () use (&$closed, $index, $window, $userClosing): bool {
                    if ($userClosing !== null) {
                        $result = $userClosing($window);
                        if (! $window->isDestroyed() && ($result === false || $result === 0)) {
                            return false;
                        }
                    }
                    $window->notifyClosing();
                    $closed[$index] = true;
                    // Closing the primary (first) window quits the app; others just close.
                    if ($index === 0) {
                        Ffi::quit();
                    }
                    return true; // let libui destroy this window now
                });
                $window->show();
            }

            Ffi::main();

            // Destroy any window still alive (e.g. the app was quit via a
            // should-quit handler or Ffi::quit() without every window being
            // closed) before uiUninit() — leaked controls make libui abort.
            foreach ($this->windows as $index => $window) {
                if ($closed[$index]) {
                    continue;
                }
                $window->notifyClosing();
                $window->destroy();
            }
        } finally {
            Ffi::uninit();
        }
    }
}
