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

    /**
     * Wrap a raw uiMenuItem* handle directly as a hand-written {@see MenuItem}
     * without creating an intermediate Generated\MenuItem.
     *
     * @internal
     */
    public static function fromHandle(\FFI\CData $handle, bool $isQuitItem = false): self
    {
        $item = self::wrap($handle);
        $item->isQuitItem = $isQuitItem;

        return $item;
    }

    /** Re-wrap a generated MenuItem handle as a hand-written Libui\MenuItem. */
    public static function fromGenerated(Generated\MenuItem $g): self
    {
        return self::wrap($g->handle());
    }

    /**
     * Registers a callback for when the menu item is clicked.
     *
     * @param callable(static, \FFI\CData): void $cb Receives this menu item and the source uiWindow handle.
     * @throws \LogicException If called on the platform Quit menu item.
     */
    public function onClicked(callable $cb): static
    {
        if ($this->isQuitItem) {
            throw new \LogicException(
                'Cannot register a click handler on the Quit menu item; libui forbids uiMenuItemOnClicked() on Quit items. '
                . 'Use App::onShouldQuit() or Ffi::onShouldQuit() instead.',
            );
        }

        return parent::onClicked($cb);
    }

    /**
     * Register a click handler that receives only this typed MenuItem.
     *
     * Unlike the raw onClicked(), this hides libui's raw uiWindow* second
     * argument (which must never be passed to the Dialogs/Ui facade). Capture
     * your typed Window via `use ($window)` if you need it for dialogs.
     *
     *   $item->onClick(fn (MenuItem $item) => $item->setChecked(! $item->checked()));
     *
     * @param callable(MenuItem):void $cb
     * @throws \LogicException If called on the platform Quit menu item.
     */
    public function onClick(callable $cb): static
    {
        return $this->onClicked(fn () => $cb($this));
    }
}
