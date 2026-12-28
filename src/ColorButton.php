<?php

declare(strict_types=1);

namespace Libui;

/**
 * ColorButton widget. Hand-editable — add convenience methods here.
 * Inherits the generated API from Generated\\ColorButton.
 */
class ColorButton extends Generated\ColorButton implements HasValue
{
    /** The selected color, for generic binding. */
    public function value(): Color
    {
        return $this->color();
    }

    /** Set the color from a {@see Color} or an `[r,g,b(,a)]` array. */
    public function setValue(mixed $value): static
    {
        return $this->setColor($value instanceof Color ? $value : Color::from($value));
    }

    /**
     * Set the button color from a {@see Color}, or from raw 0..1 float channels
     * (the generated signature still works).
     */
    public function setColor(Color|float $r, float $g = 0.0, float $b = 0.0, float $a = 1.0): static
    {
        if ($r instanceof Color) {
            return parent::setColor($r->r, $r->g, $r->b, $r->a);
        }

        return parent::setColor($r, $g, $b, $a);
    }

    /**
     * The currently selected color as a {@see Color}.
     */
    public function color(): Color
    {
        $ffi = Ffi::get();
        $r = $ffi->new('double');
        $g = $ffi->new('double');
        $b = $ffi->new('double');
        $a = $ffi->new('double');

        $ffi->uiColorButtonColor($this->handle(), \FFI::addr($r), \FFI::addr($g), \FFI::addr($b), \FFI::addr($a));

        return Color::rgba($r->cdata, $g->cdata, $b->cdata, $a->cdata);
    }
}
