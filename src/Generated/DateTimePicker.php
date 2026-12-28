<?php

declare(strict_types=1);

namespace Libui\Generated;

use Libui\Control;

/**
 * GENERATED wrapper for libui `uiDateTimePicker`. DO NOT EDIT — run `composer regen`.
 * Add convenience methods in a hand-written Libui\\DateTimePicker subclass instead.
 *
 * @generated from libui-ng ui.h by tools/generate.php
 */
class DateTimePicker extends Control
{
    /**
     * Creates a new date and time picker.
     *
     * libui: uiNewDateTimePicker
     */
    public function __construct()
    {
        \Libui\Ffi::assertInitialized();
        $this->initializeHandle(\Libui\Ffi::get()->uiNewDateTimePicker());
    }

    /**
     * Creates a new date picker.
     *
     * libui: uiNewDatePicker
     */
    public static function dateOnly(): static
    {
        \Libui\Ffi::assertInitialized();
        return static::wrap(\Libui\Ffi::get()->uiNewDatePicker());
    }

    /**
     * Creates a new time picker.
     *
     * libui: uiNewTimePicker
     */
    public static function timeOnly(): static
    {
        \Libui\Ffi::assertInitialized();
        return static::wrap(\Libui\Ffi::get()->uiNewTimePicker());
    }

    /**
     * Registers a callback for when the date time picker value is changed by the user.
     *
     * @param callable(static): void $cb Receives this widget.
     * @note The callback is not triggered when calling uiDateTimePickerSetTime().
     * @note Only one callback can be registered at a time.
     * @note Registering a second handler supersedes the first at the C level; the prior trampoline stays retained for the lifetime of this object.
     *
     * libui: uiDateTimePickerOnChanged
     */
    public function onChanged(callable $cb): static
    {
        $fn = static::keep(function ($sender, $data) use ($cb) {
            try {
                $cb($this);
            } catch (\Throwable $exception) {
                \fwrite(\STDERR, "[onChanged] {$exception->getMessage()}\n");
            }
        });
        \Libui\Ffi::get()->uiDateTimePickerOnChanged($this->handle(), $fn, null);
        return $this;
    }
}
