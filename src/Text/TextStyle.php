<?php

declare(strict_types=1);

namespace Libui\Text;

use Libui\Color;
use Libui\Generated\Enum\TextItalic;
use Libui\Generated\Enum\TextStretch;
use Libui\Generated\Enum\TextWeight;
use Libui\Generated\Enum\Underline;

/**
 * High-level text style that can produce both a default layout font and span
 * attributes for an AttributedString.
 */
final readonly class TextStyle
{
    public ?Color $color;

    public ?Color $background;

    /**
     * @param Color|array{float,float,float}|array{float,float,float,float}|null $color
     * @param Color|array{float,float,float}|array{float,float,float,float}|null $background
     */
    public function __construct(
        public ?string $family = null,
        public ?float $size = null,
        public ?TextWeight $weight = null,
        public ?TextItalic $italic = null,
        public ?TextStretch $stretch = null,
        Color|array|null $color = null,
        Color|array|null $background = null,
        public ?Underline $underline = null,
    ) {
        $this->color = $color === null ? null : Color::from($color);
        $this->background = $background === null ? null : Color::from($background);
    }

    /**
     * @param Color|array{float,float,float}|array{float,float,float,float}|null $color
     * @param Color|array{float,float,float}|array{float,float,float,float}|null $background
     */
    public function with(
        ?string $family = null,
        ?float $size = null,
        ?TextWeight $weight = null,
        ?TextItalic $italic = null,
        ?TextStretch $stretch = null,
        Color|array|null $color = null,
        Color|array|null $background = null,
        ?Underline $underline = null,
    ): self {
        return new self(
            family: $family ?? $this->family,
            size: $size ?? $this->size,
            weight: $weight ?? $this->weight,
            italic: $italic ?? $this->italic,
            stretch: $stretch ?? $this->stretch,
            color: $color ?? $this->color,
            background: $background ?? $this->background,
            underline: $underline ?? $this->underline,
        );
    }

    /**
     * Merge another style's non-null fields on top of this style, preserving
     * any properties left unset on $override.
     */
    public function merge(self $override): self
    {
        return new self(
            family: $override->family ?? $this->family,
            size: $override->size ?? $this->size,
            weight: $override->weight ?? $this->weight,
            italic: $override->italic ?? $this->italic,
            stretch: $override->stretch ?? $this->stretch,
            color: $override->color ?? $this->color,
            background: $override->background ?? $this->background,
            underline: $override->underline ?? $this->underline,
        );
    }

    public function font(): FontDescriptor
    {
        return new FontDescriptor(
            $this->family ?? 'Arial',
            $this->size ?? 14.0,
            $this->weight ?? TextWeight::Normal,
            $this->italic ?? TextItalic::Normal,
            $this->stretch ?? TextStretch::Normal,
        );
    }

    /** @return list<Attribute> */
    public function attributes(): array
    {
        $attributes = [];

        if ($this->family !== null) {
            $attributes[] = Attribute::family($this->family);
        }
        if ($this->size !== null) {
            $attributes[] = Attribute::size($this->size);
        }
        if ($this->weight !== null) {
            $attributes[] = Attribute::weight($this->weight);
        }
        if ($this->italic !== null) {
            $attributes[] = Attribute::italic($this->italic);
        }
        if ($this->stretch !== null) {
            $attributes[] = Attribute::stretch($this->stretch);
        }
        if ($this->color !== null) {
            $attributes[] = Attribute::color($this->color);
        }
        if ($this->background !== null) {
            $attributes[] = Attribute::background($this->background);
        }
        if ($this->underline !== null) {
            $attributes[] = Attribute::underline($this->underline);
        }

        return $attributes;
    }
}
