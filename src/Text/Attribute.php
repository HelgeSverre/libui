<?php

declare(strict_types=1);

namespace Libui\Text;

use Libui\Color;
use Libui\Ffi;
use Libui\Generated\Enum\AttributeType;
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

    private readonly \FFI\CData $attr;
    private bool $transferred = false;
    private bool $freed = true;
    private readonly int $start;
    private readonly int $end;

    /**
     * Create an attribute with a range.
     * The attribute type and additional parameters vary by type:
     * - Family: (AttributeType::Family, start, end, string $family)
     * - Size: (AttributeType::Size, start, end, float $size)
     * - Weight: (AttributeType::Weight, start, end, TextWeight $weight)
     * - Italic: (AttributeType::Italic, start, end, TextItalic $italic)
     * - Stretch: (AttributeType::Stretch, start, end, TextStretch $stretch)
     * - Color: (AttributeType::Color, start, end, float $r, float $g, float $b, float $a)
     * - Background: (AttributeType::Background, start, end, float $r, float $g, float $b, float $a)
     * - Underline: (AttributeType::Underline, start, end, Underline $underline)
     * - UnderlineColor: (AttributeType::UnderlineColor, start, end, UnderlineColor $color, [r, g, b, a])
     * - Features: (AttributeType::Features, start, end, OpenTypeFeatures $features)
     */
    public function __construct(AttributeType $type, int $start, int $end, mixed ...$params)
    {
        Ffi::assertInitialized();
        $ffi = Ffi::get();
        $this->start = $start;
        $this->end = $end;

        switch ($type) {
            case AttributeType::Family:
                $this->attr = $ffi->uiNewFamilyAttribute($params[0] ?? 'Arial');
                break;
            case AttributeType::Size:
                $this->attr = $ffi->uiNewSizeAttribute($params[0] ?? 14.0);
                break;
            case AttributeType::Weight:
                $this->attr = $ffi->uiNewWeightAttribute(($params[0] ?? TextWeight::Normal)->value);
                break;
            case AttributeType::Italic:
                $this->attr = $ffi->uiNewItalicAttribute(($params[0] ?? TextItalic::Normal)->value);
                break;
            case AttributeType::Stretch:
                $this->attr = $ffi->uiNewStretchAttribute(($params[0] ?? TextStretch::Normal)->value);
                break;
            case AttributeType::Color:
                $this->attr = $ffi->uiNewColorAttribute(
                    $params[0] ?? 0.0,
                    $params[1] ?? 0.0,
                    $params[2] ?? 0.0,
                    $params[3] ?? 1.0,
                );
                break;
            case AttributeType::Background:
                $this->attr = $ffi->uiNewBackgroundAttribute(
                    $params[0] ?? 0.0,
                    $params[1] ?? 0.0,
                    $params[2] ?? 0.0,
                    $params[3] ?? 1.0,
                );
                break;
            case AttributeType::Underline:
                $this->attr = $ffi->uiNewUnderlineAttribute(($params[0] ?? Underline::None)->value);
                break;
            case AttributeType::UnderlineColor:
                // uiNewUnderlineColorAttribute takes (uiUnderlineColor u, double r, double g, double b, double a)
                // If only the enum is provided, use black as default
                $color = ($params[0] ?? UnderlineColor::Custom)->value;
                $r = $params[1] ?? 0.0;
                $g = $params[2] ?? 0.0;
                $b = $params[3] ?? 0.0;
                $a = $params[4] ?? 1.0;
                $this->attr = $ffi->uiNewUnderlineColorAttribute($color, $r, $g, $b, $a);
                break;
            case AttributeType::Features:
                if (! ($params[0] ?? null) instanceof OpenTypeFeatures) {
                    throw new \InvalidArgumentException(
                        'AttributeType::Features requires an OpenTypeFeatures instance as the first parameter.',
                    );
                }
                // libui clones the features; the OpenTypeFeatures keeps ownership of its own otf.
                $this->attr = $ffi->uiNewFeaturesAttribute($params[0]->handle());
                break;
            default:
                throw new \InvalidArgumentException("Unsupported attribute type: {$type->name}");
        }
        $this->freed = false;
        Lifecycle::registerDrawingResource($this);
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

    public function getStart(): int
    {
        return $this->start;
    }

    public function getEnd(): int
    {
        return $this->end;
    }

    // Static factory methods for backwards compatibility

    public static function family(string $family): self
    {
        return new self(AttributeType::Family, 0, 0, $family);
    }

    public static function size(float $size): self
    {
        return new self(AttributeType::Size, 0, 0, $size);
    }

    public static function weight(TextWeight $weight): self
    {
        return new self(AttributeType::Weight, 0, 0, $weight);
    }

    public static function italic(TextItalic $italic): self
    {
        return new self(AttributeType::Italic, 0, 0, $italic);
    }

    public static function stretch(TextStretch $stretch): self
    {
        return new self(AttributeType::Stretch, 0, 0, $stretch);
    }

    /** Text color from a {@see Color}, or from raw 0..1 float channels. */
    public static function color(Color|float $r, float $g = 0.0, float $b = 0.0, float $a = 1.0): self
    {
        if ($r instanceof Color) {
            return new self(AttributeType::Color, 0, 0, $r->r, $r->g, $r->b, $r->a);
        }

        return new self(AttributeType::Color, 0, 0, $r, $g, $b, $a);
    }

    /** Text color from a {@see Color}. */
    public static function fromColor(Color $color): self
    {
        return self::color($color);
    }

    /** Color from a 0xRRGGBB integer (mirrors Brush::rgb). */
    public static function rgb(int $hex, float $a = 1.0): self
    {
        return self::fromColor(Color::rgb($hex, $a));
    }

    /** Background color from a {@see Color}, or from raw 0..1 float channels. */
    public static function background(Color|float $r, float $g = 0.0, float $b = 0.0, float $a = 1.0): self
    {
        if ($r instanceof Color) {
            return new self(AttributeType::Background, 0, 0, $r->r, $r->g, $r->b, $r->a);
        }

        return new self(AttributeType::Background, 0, 0, $r, $g, $b, $a);
    }

    /** Background color from a {@see Color}. */
    public static function backgroundFromColor(Color $color): self
    {
        return self::background($color);
    }

    public static function underline(Underline $underline = Underline::Single): self
    {
        return new self(AttributeType::Underline, 0, 0, $underline);
    }

    public static function underlineColor(UnderlineColor $color, ?Color $customColor = null): self
    {
        if ($customColor === null) {
            return new self(AttributeType::UnderlineColor, 0, 0, $color);
        }

        return new self(
            AttributeType::UnderlineColor,
            0,
            0,
            $color,
            $customColor->r,
            $customColor->g,
            $customColor->b,
            $customColor->a,
        );
    }

    public static function features(OpenTypeFeatures $features): self
    {
        return new self(AttributeType::Features, 0, 0, $features);
    }
}
