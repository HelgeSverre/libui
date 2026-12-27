<?php

declare(strict_types=1);

namespace Libui;

use Libui\Exception\MenuOrderException;

/**
 * Menu widget. Hand-editable — add convenience methods here.
 * Inherits the generated API from Generated\\Menu.
 *
 * Enforces libui's "menus before the first window" rule and adds an inline
 * onClick variant on the append helpers.
 */
class Menu extends Generated\Menu
{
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
    public function appendItem(string $name, ?callable $onClick = null): MenuItem
    {
        $this->assertMenusUnlocked('appendItem');
        $item = MenuItem::fromHandle(Ffi::get()->uiMenuAppendItem($this->handle(), $name));
        if ($onClick !== null) {
            $item->onClick($onClick);
        }
        return $item;
    }

    /** Append a check item, optionally wiring a clean fn(MenuItem $item) handler. */
    public function appendCheckItem(string $name, ?callable $onClick = null): MenuItem
    {
        $this->assertMenusUnlocked('appendCheckItem');
        $item = MenuItem::fromHandle(Ffi::get()->uiMenuAppendCheckItem($this->handle(), $name));
        if ($onClick !== null) {
            $item->onClick($onClick);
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
     * Note: libui forbids registering an `onClick()` / `onClicked()` handler on
     * the Quit item (calling either throws `\LogicException`); use
     * {@see App::onShouldQuit()} or {@see Ffi::onShouldQuit()} instead.
     */
    public function appendQuitItem(): MenuItem
    {
        $this->assertMenusUnlocked('appendQuitItem');

        return MenuItem::fromHandle(Ffi::get()->uiMenuAppendQuitItem($this->handle()), isQuitItem: true);
    }

    /** The platform Preferences item, as a hand-wrapped {@see MenuItem}, optionally wiring an onClick handler. */
    public function appendPreferencesItem(?callable $onClick = null): MenuItem
    {
        $this->assertMenusUnlocked('appendPreferencesItem');
        $item = MenuItem::fromHandle(Ffi::get()->uiMenuAppendPreferencesItem($this->handle()));
        if ($onClick !== null) {
            $item->onClick($onClick);
        }
        return $item;
    }

    /** The platform About item, as a hand-wrapped {@see MenuItem}, optionally wiring an onClick handler. */
    public function appendAboutItem(?callable $onClick = null): MenuItem
    {
        $this->assertMenusUnlocked('appendAboutItem');
        $item = MenuItem::fromHandle(Ffi::get()->uiMenuAppendAboutItem($this->handle()));
        if ($onClick !== null) {
            $item->onClick($onClick);
        }
        return $item;
    }
}
