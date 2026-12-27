<?php

declare(strict_types=1);

namespace Libui\Draw\Params;

use Libui\Generated\Flags\Modifiers;

/** A PHP view of uiAreaMouseScrollEvent. */
final readonly class AreaScrollEvent
{
    public function __construct(
        public float $x,
        public float $y,
        public float $areaWidth,
        public float $areaHeight,
        // Scroll amount in wheel "steps": one notch = +/-1.0 (fractional for
        // trackpads). Positive deltaY scrolls towards the content end (wheel
        // rolled down); positive deltaX towards the right.
        public float $deltaX,
        public float $deltaY,
        public int $modifiers, // bitmask, see Generated\Flags\Modifiers
    ) {}

    public static function fromCData(\FFI\CData $e): self
    {
        return new self(
            $e->X,
            $e->Y,
            $e->AreaWidth,
            $e->AreaHeight,
            $e->DeltaX,
            $e->DeltaY,
            $e->Modifiers,
        );
    }

    /** Whether the given modifier flag (see {@see Modifiers}) was held. */
    public function hasModifier(int $flag): bool
    {
        return Modifiers::has($this->modifiers, $flag);
    }
}
