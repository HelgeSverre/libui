<?php

declare(strict_types=1);

namespace Libui\Text;

use Libui\Color;
use Libui\Ffi;
use Libui\Generated\Enum\TextItalic;
use Libui\Generated\Enum\TextStretch;
use Libui\Generated\Enum\TextWeight;
use Libui\Generated\Enum\Underline;
use Libui\Generated\Enum\UnderlineColor;
use Libui\Lifecycle;

/**
 * A single text attribute (a family, size, weight, color, …) built via one of
 * the static factories and applied to a range of an AttributedString.
 *
 * Each factory calls the matching uiNew*Attribute, which returns an owned
 * uiAttribute*. Once the attribute is handed to
 * AttributedString::setAttribute() the string takes ownership of it, so this
 * wrapper frees unused attributes and transfers each native pointer only once.
 */
final class Attribute
{
    /** Native ownership cannot be duplicated by PHP object cloning. */
    private function __clone(): void {}

    private bool $transferred = false;
    private bool $freed = false;

    private function __construct(
        private readonly \FFI\CData $attr,
    ) {
        Lifecycle::registerDrawingResource($this);
    }

    private static function ffi(): \FFI
    {
        Ffi::assertInitialized();
        return Ffi::get();
    }

    public function handle(): \FFI\CData
    {
        if ($this->transferred || $this->freed) {
            throw new \LogicException('This attribute has already been transferred or freed. Create a new attribute for each application.');
        }
        return $this->attr;
    }

    /** Transfer ownership to an attributed string exactly once. @internal */
    public function transferHandle(): \FFI\CData
    {
        $handle = $this->handle();
        $this->transferred = true;
        return $handle;
    }

    /** Release an attribute that has not been transferred to native text. */
    public function free(): void
    {
        if ($this->freed || $this->transferred) {
            return;
        }
        Ffi::get()->uiFreeAttribute($this->attr);
        $this->freed = true;
    }

    public function __destruct()
    {
        $this->free();
    }

    public static function family(string $family): self
    {
        if (\str_contains($family, "\0") || \preg_match('//u', $family) !== 1) {
            throw new \InvalidArgumentException('Font family must be valid UTF-8 without NUL bytes.');
        }

        return new self(self::ffi()->uiNewFamilyAttribute($family));
    }

    public static function size(float $size): self
    {
        if (! \is_finite($size) || $size <= 0.0) {
            throw new \InvalidArgumentException('Font size must be a finite positive number.');
        }

        return new self(self::ffi()->uiNewSizeAttribute($size));
    }

    public static function weight(TextWeight $weight): self
    {
        return new self(self::ffi()->uiNewWeightAttribute($weight->value));
    }

    public static function italic(TextItalic $italic): self
    {
        return new self(self::ffi()->uiNewItalicAttribute($italic->value));
    }

    public static function stretch(TextStretch $stretch): self
    {
        return new self(self::ffi()->uiNewStretchAttribute($stretch->value));
    }

    /** Text color from a {@see Color}, or from raw 0..1 float channels. */
    public static function color(Color|float $r, float $g = 0.0, float $b = 0.0, float $a = 1.0): self
    {
        if ($r instanceof Color) {
            return new self(self::ffi()->uiNewColorAttribute($r->r, $r->g, $r->b, $r->a));
        }

        return new self(self::ffi()->uiNewColorAttribute($r, $g, $b, $a));
    }

    /** Color from a 0xRRGGBB integer (mirrors Brush::rgb). */
    public static function rgb(int $hex, float $a = 1.0): self
    {
        return self::color(Color::rgb($hex, $a));
    }

    /** Background color from a {@see Color}, or from raw 0..1 float channels. */
    public static function background(Color|float $r, float $g = 0.0, float $b = 0.0, float $a = 1.0): self
    {
        if ($r instanceof Color) {
            return new self(self::ffi()->uiNewBackgroundAttribute($r->r, $r->g, $r->b, $r->a));
        }

        return new self(self::ffi()->uiNewBackgroundAttribute($r, $g, $b, $a));
    }

    public static function underline(Underline $underline = Underline::Single): self
    {
        return new self(self::ffi()->uiNewUnderlineAttribute($underline->value));
    }

    public static function underlineColor(UnderlineColor $color, ?Color $customColor = null): self
    {
        return new self(self::ffi()->uiNewUnderlineColorAttribute(
            $color->value,
            $customColor->r ?? 0.0,
            $customColor->g ?? 0.0,
            $customColor->b ?? 0.0,
            $customColor->a ?? 1.0,
        ));
    }

    public static function features(OpenTypeFeatures $features): self
    {
        // libui clones the features; the OpenTypeFeatures keeps ownership of its own otf.
        return new self(self::ffi()->uiNewFeaturesAttribute($features->handle()));
    }
}
