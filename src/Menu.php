<?php

declare(strict_types=1);

namespace Libui;

use Libui\Exception\MenuOrderException;

/**
 * Menu widget. Hand-editable — add convenience methods here.
 * Inherits the generated API from Generated\\Menu.
 *
 * Enforces libui's "menus before the first window" rule and adds an inline
 * onClicked variant on the append helpers.
 */
class Menu extends Generated\Menu
{
    private static bool $hasQuitItem = false;

    private static bool $hasPreferencesItem = false;

    private static bool $hasAboutItem = false;

    public function __construct(string $name)
    {
        if (Window::menusLocked()) {
            throw new MenuOrderException(
                "Menu '{$name}' was created after a Window already exists. libui requires "
                . 'every menu to be built BEFORE the first window. Move all `new Menu(...)` '
                . 'calls above your first `new Window(...)`.',
            );
        }
        parent::__construct($name);
    }

    /**
     * Reset per-session tracking of singleton standard menu items. Called
     * automatically by Ffi::uninit() at shutdown; also used in tests alongside
     * Window::resetMenuLock().
     *
     * @internal
     */
    public static function resetStandardItems(): void
    {
        self::$hasQuitItem = false;
        self::$hasPreferencesItem = false;
        self::$hasAboutItem = false;
    }

    private function assertMenusUnlocked(string $action): void
    {
        if (Window::menusLocked()) {
            throw new MenuOrderException(
                "Cannot call Menu::{$action}() after a Window already exists. libui requires "
                . 'every menu and menu item to be built BEFORE the first window. Move all menu '
                . 'construction above your first `new Window(...)`.',
            );
        }
    }

    /** Append a clickable item, optionally wiring a clean fn(MenuItem $item) handler. */
    public function appendItem(string $name, ?callable $onClicked = null): MenuItem
    {
        $this->assertMenusUnlocked('appendItem');
        Ffi::assertUtf8($name, 'Menu item name');
        $item = MenuItem::fromHandle(Ffi::get()->uiMenuAppendItem($this->handle(), $name));
        if ($onClicked !== null) {
            $item->onClicked($onClicked);
        }
        return $item;
    }

    /** Append a check item, optionally wiring a clean fn(MenuItem $item) handler. */
    public function appendCheckItem(string $name, ?callable $onClicked = null): MenuItem
    {
        $this->assertMenusUnlocked('appendCheckItem');
        Ffi::assertUtf8($name, 'Menu item name');
        $item = MenuItem::fromHandle(Ffi::get()->uiMenuAppendCheckItem($this->handle(), $name), isCheckItem: true);
        if ($onClicked !== null) {
            $item->onClicked($onClicked);
        }
        return $item;
    }

    /** Append a separator item. */
    public function appendSeparator(): static
    {
        $this->assertMenusUnlocked('appendSeparator');

        return parent::appendSeparator();
    }

    /**
     * The platform Quit item, as a hand-wrapped {@see MenuItem}.
     *
     * Note: libui forbids registering an `onClicked()` handler on the Quit item
     * (calling it throws `\LogicException`); use {@see App::onShouldQuit()} or
     * {@see Ffi::onShouldQuit()} instead.
     */
    public function appendQuitItem(): MenuItem
    {
        $this->assertMenusUnlocked('appendQuitItem');
        if (self::$hasQuitItem) {
            throw new \LogicException('Cannot append more than one Quit menu item per application.');
        }

        $item = MenuItem::fromHandle(Ffi::get()->uiMenuAppendQuitItem($this->handle()), isQuitItem: true);
        self::$hasQuitItem = true;

        return $item;
    }

    /** The platform Preferences item, as a hand-wrapped {@see MenuItem}, optionally wiring an onClicked handler. */
    public function appendPreferencesItem(?callable $onClicked = null): MenuItem
    {
        $this->assertMenusUnlocked('appendPreferencesItem');
        if (self::$hasPreferencesItem) {
            throw new \LogicException('Cannot append more than one Preferences menu item per application.');
        }

        $item = MenuItem::fromHandle(Ffi::get()->uiMenuAppendPreferencesItem($this->handle()));
        self::$hasPreferencesItem = true;
        if ($onClicked !== null) {
            $item->onClicked($onClicked);
        }
        return $item;
    }

    /** The platform About item, as a hand-wrapped {@see MenuItem}, optionally wiring an onClicked handler. */
    public function appendAboutItem(?callable $onClicked = null): MenuItem
    {
        $this->assertMenusUnlocked('appendAboutItem');
        if (self::$hasAboutItem) {
            throw new \LogicException('Cannot append more than one About menu item per application.');
        }

        $item = MenuItem::fromHandle(Ffi::get()->uiMenuAppendAboutItem($this->handle()));
        self::$hasAboutItem = true;
        if ($onClicked !== null) {
            $item->onClicked($onClicked);
        }
        return $item;
    }
}
