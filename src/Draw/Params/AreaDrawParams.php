<?php

declare(strict_types=1);

namespace Libui\Draw\Params;

/** Dimensions passed to an area's draw handler (a PHP view of uiAreaDrawParams). */
final readonly class AreaDrawParams
{
    public function __construct(
        public float $areaWidth,
        public float $areaHeight,
        public float $clipX,
        public float $clipY,
        public float $clipWidth,
        public float $clipHeight,
    ) {}

    public static function fromCData(\FFI\CData $p): self
    {
        return new self(
            $p->AreaWidth,
            $p->AreaHeight,
            $p->ClipX,
            $p->ClipY,
            $p->ClipWidth,
            $p->ClipHeight,
        );
    }
}
