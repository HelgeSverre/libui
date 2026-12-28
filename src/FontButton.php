<?php

declare(strict_types=1);

namespace Libui;

use Libui\Text\FontDescriptor;

/**
 * FontButton widget. Hand-editable — add convenience methods here.
 * Inherits the generated API from Generated\\FontButton.
 *
 * Note: libui has no font *setter* — the font is chosen by the user through the
 * native font dialog — so this exposes only a typed getter.
 */
class FontButton extends Generated\FontButton
{
    /**
     * The currently selected font as a typed {@see FontDescriptor}, freeing
     * libui's allocated copy.
     */
    public function font(): FontDescriptor
    {
        $ffi = Ffi::get();
        $desc = $ffi->new('uiFontDescriptor');

        $ffi->uiFontButtonFont($this->handle(), \FFI::addr($desc)); // libui fills $desc (and allocates Family)
        try {
            return FontDescriptor::fromCData($desc); // copies the family into a PHP buffer
        } finally {
            $ffi->uiFreeFontButtonFont(\FFI::addr($desc)); // always free libui's Family allocation
        }
    }
}
