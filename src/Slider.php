<?php

declare(strict_types=1);

namespace Libui;

/**
 * Slider widget. Hand-editable — add convenience methods here.
 * Inherits the generated API from Generated\\Slider.
 */
class Slider extends Generated\Slider implements HasValue
{
    /** @throws \InvalidArgumentException If $min equals $max. */
    public function __construct(int $min, int $max)
    {
        if ($min === $max) {
            throw new \InvalidArgumentException("Slider min and max must differ, got {$min}.");
        }

        parent::__construct($min, $max);
    }

    /** @throws \InvalidArgumentException If $min equals $max. */
    public function setRange(int $min, int $max): static
    {
        if ($min === $max) {
            throw new \InvalidArgumentException("Slider min and max must differ, got {$min}.");
        }

        return parent::setRange($min, $max);
    }

    // value(): int is inherited from the generated class and satisfies HasValue.
    public function setValue(mixed $value): static
    {
        return parent::setValue((int) $value);
    }
}
