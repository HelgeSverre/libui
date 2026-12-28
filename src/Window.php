<?php

declare(strict_types=1);

namespace Libui;

use Libui\Generated\Enum\WindowCornerStyle;

/**
 * Top-level window. Adds lifecycle sugar on top of the generated API: sensible
 * constructor defaults, an onClose() cleanup hook, and a one-call run().
 */
class Window extends Generated\Window
{
    /** True once any Window has been constructed this process — menus are then locked. */
    private static bool $menusLocked = false;

    /** @var (callable():void)|null */
    private $onClose = null;

    /** @var (callable(static): (bool|int))|null */
    private $closingHandler = null;

    private bool $closeNotified = false;

    /** Active titlebar drag handle, cleared automatically before detach or destruction. */
    private ?Control $titlebar = null;

    /** Content size requested at construction or last setContentSize(); the fallback for {@see contentSize()}. */
    private int $width = 640;

    private int $height = 480;

    public function __construct(string $title, int $width = 640, int $height = 480, bool $hasMenubar = false)
    {
        parent::__construct($title, $width, $height, $hasMenubar);
        $this->width = $width;
        $this->height = $height;
        self::$menusLocked = true; // libui freezes the menu list at first window creation
    }

    /** Whether any Window has been created (after which new Menus are illegal). */
    public static function menusLocked(): bool
    {
        return self::$menusLocked;
    }

    /**
     * Reset the menu-ordering lock. Called automatically by Ffi::uninit() at
     * shutdown; also used in tests to keep PHP-side ordering checks independent.
     *
     * @internal
     */
    public static function resetMenuLock(): void
    {
        self::$menusLocked = false;
    }

    /** A Dialogs facade bound to this window as the parent. */
    public function dialogs(): Dialogs
    {
        return new Dialogs($this);
    }

    /** Returns the window's corner style. */
    public function cornerStyle(): WindowCornerStyle
    {
        return WindowCornerStyle::from(Ffi::get()->uiWindowGetCornerStyle($this->handle()));
    }

    /**
     * Designates a descendant control as the window's draggable titlebar, or clears it with null.
     *
     * The control must be a live, non-Window uiControl currently attached inside this window's
     * widget tree; detaching or destroying the titlebar (or this window) clears the native
     * reference automatically to prevent use-after-free.
     *
     * @throws \LogicException If $titlebar is destroyed, not a uiControl, a Window, or not owned by this window.
     */
    public function setTitlebar(?Control $titlebar): static
    {
        $this->assertAlive();
        if ($titlebar !== null) {
            $titlebar->asControl();
            if ($titlebar instanceof Generated\Window) {
                throw new \LogicException('A Window cannot be used as a titlebar.');
            }
            if (! $this->ownsDescendant($titlebar)) {
                throw new \LogicException('Titlebar control must be attached as a descendant of this window.');
            }
        }

        parent::setTitlebar($titlebar);
        $this->titlebar = $titlebar;

        return $this;
    }

    protected function onDescendantDetached(Control $detached): void
    {
        if ($this->titlebar !== null && ($this->titlebar === $detached || $detached->ownsDescendant($this->titlebar))) {
            $this->clearTitlebar();
        }
    }

    protected function markDestroyed(): void
    {
        if (! $this->isDestroyed() && $this->titlebar !== null) {
            $this->clearTitlebar();
        }
        parent::markDestroyed();
    }

    private function clearTitlebar(): void
    {
        if ($this->titlebar === null) {
            return;
        }
        $this->titlebar = null;
        if (! $this->isDestroyed() && Ffi::isInitialized()) {
            Ffi::get()->uiWindowSetTitlebar($this->handle(), null);
        }
    }

    /**
     * Center the window on the primary display.
     *
     * libui exposes no screen-size API, so the dimensions must come from
     * somewhere. On macOS they are detected automatically (a pure-C CoreGraphics
     * probe — no extra toolchain); on every other platform, or to target a
     * specific display, pass them explicitly:
     *
     *     $window->centered();            // macOS: auto-detected
     *     $window->centered(1920, 1080);  // anywhere: explicit
     *
     * Positioning is a hint that some Unix window managers ignore (see
     * {@see setPosition()}). Call before {@see show()} to place the window on open.
     *
     * @param int|null $screenWidth  Target display width in points, or null to auto-detect.
     * @param int|null $screenHeight Target display height in points, or null to auto-detect.
     * @throws \RuntimeException If no dimensions are given and the screen size can't be detected.
     */
    public function centered(?int $screenWidth = null, ?int $screenHeight = null): static
    {
        if ($screenWidth === null || $screenHeight === null) {
            $screen = self::detectScreenSize();
            if ($screen === null) {
                throw new \RuntimeException(
                    'Window::centered() cannot detect the screen size on this platform. Pass explicit dimensions, e.g. $window->centered(1920, 1080).',
                );
            }
            [$screenWidth, $screenHeight] = $screen;
        }

        [$winWidth, $winHeight] = $this->contentSize();

        return $this->setPosition(
            (int) \max(0, ($screenWidth - $winWidth) / 2),
            (int) \max(0, ($screenHeight - $winHeight) / 2),
        );
    }

    /**
     * Sets the window content size and updates the fallback dimensions used by {@see contentSize()}.
     */
    public function setContentSize(int $width, int $height): static
    {
        parent::setContentSize($width, $height);
        $this->width = $width;
        $this->height = $height;

        return $this;
    }

    /**
     * The window's current content size, falling back to the constructed or last
     * set size when libui reports a non-positive value (it may on Unix before layout).
     *
     * The content size excludes window decorations like menus or title bars.
     *
     * @return array{int, int} [width, height]
     */
    public function contentSize(): array
    {
        $out = Ffi::get()->new('int[2]');
        Ffi::get()->uiWindowContentSize($this->handle(), \FFI::addr($out[0]), \FFI::addr($out[1]));

        return [
            $out[0] > 0 ? $out[0] : $this->width,
            $out[1] > 0 ? $out[1] : $this->height,
        ];
    }

    /**
     * The window's current position, measured from the top-left of the screen.
     *
     * @note May return inaccurate or dummy values on Unix platforms.
     *
     * @return array{int, int} [x, y]
     */
    public function position(): array
    {
        $out = Ffi::get()->new('int[2]');
        Ffi::get()->uiWindowPosition($this->handle(), \FFI::addr($out[0]), \FFI::addr($out[1]));

        return [$out[0], $out[1]];
    }

    /**
     * Best-effort primary-display size in points, cached for the process.
     *
     * macOS only, via the pure-C CoreGraphics functions (the framework ships
     * with the OS, so this stays true to libui's "no extra toolchain" promise).
     * Returns null on any other platform or if the probe fails, leaving the
     * caller to supply dimensions explicitly.
     *
     * @return array{int, int}|null [width, height], or null if unavailable.
     */
    private static function detectScreenSize(): ?array
    {
        /** @var array{int, int}|null $size */
        static $size = null;
        static $probed = false;

        if ($probed) {
            return $size;
        }
        $probed = true;

        if (\PHP_OS_FAMILY !== 'Darwin') {
            return null;
        }

        try {
            $cg = \FFI::cdef(
                'typedef uint32_t CGDirectDisplayID;'
                . 'typedef struct { double x; double y; } CGPoint;'
                . 'typedef struct { double width; double height; } CGSize;'
                . 'typedef struct { CGPoint origin; CGSize size; } CGRect;'
                . 'CGDirectDisplayID CGMainDisplayID(void);'
                . 'CGRect CGDisplayBounds(CGDirectDisplayID display);',
                '/System/Library/Frameworks/CoreGraphics.framework/CoreGraphics',
            );
            // @phpstan-ignore-next-line dynamic CoreGraphics FFI calls on a local \FFI handle
            $bounds = $cg->CGDisplayBounds($cg->CGMainDisplayID());
            $size = [(int) $bounds->size->width, (int) $bounds->size->height];
        } catch (\Throwable) {
            $size = null;
        }

        return $size;
    }

    /**
     * Track destruction when libui accepts the closing callback. This keeps
     * destroy() safe in afterClose cleanup even when the OS closed the window.
     *
     * @param callable(static): (bool|int) $cb
     */
    public function onClosing(callable $cb): static
    {
        $this->closingHandler = $cb;

        return $this->registerNativeOnClosing($cb);
    }

    /**
     * Register a native onClosing trampoline without overwriting the recorded
     * user handler. Used by {@see Window::run()} and {@see App::run()} to compose
     * lifecycle shutdown around a user-registered onClosing() callback.
     *
     * @param callable(static): (bool|int) $cb
     * @internal
     */
    public function registerNativeOnClosing(callable $cb): static
    {
        return parent::onClosing(function () use ($cb) {
            $result = $cb($this);
            // A callback may explicitly destroy the window; libui must then
            // avoid destroying the same native pointer a second time.
            if ($this->isDestroyed()) {
                return false;
            }
            if ($result !== false && $result !== 0) {
                $this->markDestroyed();
            }
            return $result;
        });
    }

    /**
     * Return any user callback previously registered via {@see onClosing()}.
     *
     * @return (callable(static): (bool|int))|null
     * @internal
     */
    public function closingHandler(): ?callable
    {
        return $this->closingHandler;
    }

    /**
     * Run cleanup when the window is closed, before the app quits. Unlike the raw
     * onClosing(), you don't manage the loop or return a value.
     */
    public function onClose(callable $cb): static
    {
        $this->onClose = $cb;
        return $this;
    }

    /** Invoke the configured cleanup when Window or App accepts a close. @internal */
    public function notifyClosing(): void
    {
        if ($this->closeNotified) {
            return;
        }
        $this->closeNotified = true;
        if ($this->onClose !== null) {
            ($this->onClose)();
        }
    }

    /**
     * Show the window and run the event loop until it closes — the all-in-one
     * entry point for a single-window app. Requires {@see Ffi::init()} to have
     * already been called (as needed to construct the Window), wires the close
     * button to quit (after any onClose() cleanup), and uninits on exit.
     *
     * $afterClose runs once the loop has returned and the window (and its child
     * controls) have been destroyed, just before libui shuts down — the safe
     * place to free native resources that outlive a control, e.g. a TableModel
     * (libui aborts if a model is freed while its table is still alive).
     *
     * For multiple windows or an app-level should-quit handler, use {@see App}.
     *
     * @infection-ignore-all
     */
    public function run(?callable $afterClose = null): void
    {
        Ffi::assertInitialized();
        $this->assertAlive();
        if (Ffi::isMainRunning()) {
            throw new \LogicException('The native main loop cannot be entered recursively.');
        }

        try {
            // Set when the loop ends via this window's own close handler: libui then
            // destroys the window for us (onClosing returning true -> uiControlDestroy).
            $closedViaHandler = false;
            $userClosing = $this->closingHandler();
            $this->registerNativeOnClosing(function () use (&$closedViaHandler, $userClosing): bool {
                if ($userClosing !== null) {
                    $result = $userClosing($this);
                    if (! $this->isDestroyed() && ($result === false || $result === 0)) {
                        return false;
                    }
                }
                $this->notifyClosing();
                $closedViaHandler = true;
                Ffi::quit();
                return true;
            });

            $this->show();
            Ffi::main();

            // If the loop ended any other way (Ffi::quit() from a key/menu handler,
            // or a borderless window with no close button), the control tree is
            // still alive — destroy it before uiUninit(), or libui aborts the
            // process reporting leaked controls. Destroying the window frees its
            // child box and area too.
            if (! $closedViaHandler) {
                $this->notifyClosing();
                $this->destroy();
            }

            if ($afterClose !== null) {
                $afterClose();
            }
        } finally {
            // Always tear libui down, even if $afterClose throws — otherwise the
            // next init() in the same process would be left in a bad state.
            Ffi::uninit();
        }
    }
}
