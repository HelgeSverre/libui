<?php

declare(strict_types=1);

namespace Libui\Draw\Params;

use Libui\Generated\Flags\Modifiers;

/** A PHP view of uiAreaMouseEvent. */
final readonly class AreaMouseEvent
{
    public function __construct(
        public float $x,
        public float $y,
        public float $areaWidth,
        public float $areaHeight,
        public int $down, // button pressed this event (0 = none)
        public int $up, // button released this event (0 = none)
        public int $count, // click count (1 = single, 2 = double)
        public int $modifiers, // bitmask, see Generated\Flags\Modifiers
        public int $held, // bitmask of buttons 1..64 currently held
    ) {}

    public static function fromCData(\FFI\CData $e): self
    {
        return new self(
            $e->X,
            $e->Y,
            $e->AreaWidth,
            $e->AreaHeight,
            $e->Down,
            $e->Up,
            $e->Count,
            $e->Modifiers,
            $e->Held1To64,
        );
    }

    /** Whether the given modifier flag (see {@see Modifiers}) was held. */
    public function hasModifier(int $flag): bool
    {
        return Modifiers::has($this->modifiers, $flag);
    }
}
