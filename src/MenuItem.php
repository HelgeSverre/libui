<?php

declare(strict_types=1);

namespace Libui;

/**
 * MenuItem widget. Hand-editable — add convenience methods here.
 * Inherits the generated API from Generated\\MenuItem.
 */
class MenuItem extends Generated\MenuItem
{
    private bool $isQuitItem = false;

    private bool $isCheckItem = false;

    /**
     * Wrap a raw uiMenuItem* handle directly as a hand-written {@see MenuItem}
     * without creating an intermediate Generated\MenuItem.
     *
     * @internal
     */
    public static function fromHandle(\FFI\CData $handle, bool $isQuitItem = false, bool $isCheckItem = false): self
    {
        $item = self::wrap($handle);
        $item->isQuitItem = $isQuitItem;
        $item->isCheckItem = $isCheckItem;

        return $item;
    }

    /**
     * Returns whether or not the menu item's checkbox is checked.
     *
     * @throws \LogicException If called on a menu item not created via {@see Menu::appendCheckItem()}.
     */
    public function checked(): bool
    {
        if (! $this->isCheckItem) {
            throw new \LogicException(
                'MenuItem::checked() can only be called on check items created via Menu::appendCheckItem().',
            );
        }

        return parent::checked();
    }

    /**
     * Sets whether or not the menu item's checkbox is checked.
     *
     * @throws \LogicException If called on a menu item not created via {@see Menu::appendCheckItem()}.
     */
    public function setChecked(bool $checked): static
    {
        if (! $this->isCheckItem) {
            throw new \LogicException(
                'MenuItem::setChecked() can only be called on check items created via Menu::appendCheckItem().',
            );
        }

        return parent::setChecked($checked);
    }

    /**
     * Registers a callback for when the menu item is clicked.
     *
     * Receives only this typed {@see MenuItem}. Capture your typed
     * {@see Window} via `use ($window)` if you need it for dialogs.
     *
     *   $item->onClicked(fn (MenuItem $item) => $item->setChecked(! $item->checked()));
     *
     * @param callable(static): void $cb Receives this menu item.
     * @throws \LogicException If called on the platform Quit menu item.
     * @note Only one callback can be registered at a time.
     * @note Registering a second handler supersedes the first at the C level; the prior trampoline stays retained for the lifetime of this object.
     */
    public function onClicked(callable $cb): static
    {
        if ($this->isQuitItem) {
            throw new \LogicException(
                'Cannot register a click handler on the Quit menu item; libui forbids uiMenuItemOnClicked() on Quit items. '
                . 'Use App::onShouldQuit() or Ffi::onShouldQuit() instead.',
            );
        }

        $fn = static::keep(function ($sender, $window, $data) use ($cb): void {
            try {
                $cb($this);
            } catch (\Throwable $exception) {
                \fwrite(\STDERR, "[onClicked] {$exception->getMessage()}\n");
            }
        });
        Ffi::get()->uiMenuItemOnClicked($this->handle(), $fn, null);

        return $this;
    }
}
