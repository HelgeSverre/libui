<?php

declare(strict_types=1);

namespace Libui\Generated;

use Libui\Control;

/**
 * GENERATED wrapper for libui `uiGroup`. DO NOT EDIT — run `composer regen`.
 * Add convenience methods in a hand-written Libui\\Group subclass instead.
 *
 * @generated from libui-ng ui.h by tools/generate.php
 */
class Group extends Control
{
    /**
     * Creates a new group.
     *
     * @param string $title Group title text.
     *
     * libui: uiNewGroup
     */
    public function __construct(string $title)
    {
        \Libui\Ffi::assertInitialized();
        \Libui\Ffi::assertUtf8($title);
        $this->initializeHandle(\Libui\Ffi::get()->uiNewGroup($title));
    }

    /**
     * Returns the group title.
     *
     * @return string The group title text.
     *
     * libui: uiGroupTitle
     */
    public function title(): string
    {
        return \Libui\Ffi::ownedString(\Libui\Ffi::get()->uiGroupTitle($this->handle()));
    }

    /**
     * Sets the group title.
     *
     * @param string $title Group title text.
     *
     * libui: uiGroupSetTitle
     */
    public function setTitle(string $title): static
    {
        \Libui\Ffi::assertUtf8($title);
        \Libui\Ffi::get()->uiGroupSetTitle($this->handle(), $title);
        return $this;
    }

    /**
     * Sets the group's child.
     *
     * @param ?\Libui\Control $c uiControl child instance, or `NULL`.
     *
     * libui: uiGroupSetChild
     */
    public function setChild(?\Libui\Control $c): static
    {
        $this->assertCanAdopt($c, true);
        \Libui\Ffi::get()->uiGroupSetChild($this->handle(), $c === null ? null : \Libui\Ffi::control($c->handle()));
        $this->replaceChild($c);
        return $this;
    }

    /**
     * Returns whether or not the group has a margin.
     *
     * @return bool `TRUE` if the group has a margin, `FALSE` otherwise.
     *
     * libui: uiGroupMargined
     */
    public function margined(): bool
    {
        return \Libui\Ffi::get()->uiGroupMargined($this->handle()) !== 0;
    }

    /**
     * Sets whether or not the group has a margin. The margin size is determined by the OS defaults.
     *
     * @param bool $margined `TRUE` to set a margin, `FALSE` otherwise.
     *
     * libui: uiGroupSetMargined
     */
    public function setMargined(bool $margined): static
    {
        \Libui\Ffi::get()->uiGroupSetMargined($this->handle(), (int) $margined);
        return $this;
    }
}
