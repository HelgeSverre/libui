<?php

declare(strict_types=1);

namespace Libui;

/**
 * ProgressBar widget. Hand-editable — add convenience methods here.
 * Inherits the generated API from Generated\\ProgressBar.
 */
class ProgressBar extends Generated\ProgressBar
{
    /**
     * Sets the progress bar value (`-1` for indeterminate, or `0..100` for percent).
     *
     * @throws \InvalidArgumentException If $n is outside `[-1, 100]`.
     */
    public function setValue(int $n): static
    {
        if ($n < -1 || $n > 100) {
            throw new \InvalidArgumentException("ProgressBar value must be between -1 and 100, got {$n}.");
        }

        return parent::setValue($n);
    }
}
