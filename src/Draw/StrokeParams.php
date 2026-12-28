<?php

declare(strict_types=1);

namespace Libui\Draw;

use Libui\Ffi;
use Libui\Generated\Enum\DrawLineCap;
use Libui\Generated\Enum\DrawLineJoin;

/**
 * Immutable stroke styling for DrawContext::stroke().
 *
 * Because StrokeParams is immutable, the underlying uiDrawStrokeParams struct
 * (and, for dashed strokes, its C dashes array) is built once lazily in
 * toCData() and cached on this object so repeated draw calls reuse the same
 * pointer without reallocating every frame.
 */
final class StrokeParams
{
    /** @var list<float> dash on/off lengths; empty = solid line */
    public readonly array $dashes;

    private ?\FFI\CData $cdata = null;
    private ?\FFI\CData $dashArray = null;
    private ?\FFI\CData $pointer = null;

    /**
     * @param float[] $dashes Dash on/off lengths; empty = solid line
     */
    public function __construct(
        public readonly float $thickness = 1.0,
        public readonly DrawLineCap $cap = DrawLineCap::Flat,
        public readonly DrawLineJoin $join = DrawLineJoin::Miter,
        public readonly float $miterLimit = 10.0,
        array $dashes = [],
        public readonly float $dashPhase = 0.0,
    ) {
        if (! \is_finite($thickness) || $thickness <= 0.0) {
            throw new \InvalidArgumentException('Stroke thickness must be a finite positive number.');
        }
        if (! \is_finite($miterLimit) || $miterLimit <= 0.0) {
            throw new \InvalidArgumentException('Stroke miter limit must be a finite positive number.');
        }
        if (! \is_finite($dashPhase)) {
            throw new \InvalidArgumentException('Stroke dash phase must be a finite number.');
        }

        $normalized = array_values($dashes);
        foreach ($normalized as $dash) {
            if (! \is_finite($dash) || $dash < 0.0) {
                throw new \InvalidArgumentException('Stroke dash lengths must be finite non-negative numbers.');
            }
        }

        $this->dashes = $normalized;
    }

    public static function solid(float $thickness = 1.0): self
    {
        return new self(thickness: $thickness);
    }

    public function withThickness(float $thickness): self
    {
        return new self($thickness, $this->cap, $this->join, $this->miterLimit, $this->dashes, $this->dashPhase);
    }

    public function withCap(DrawLineCap $cap): self
    {
        return new self($this->thickness, $cap, $this->join, $this->miterLimit, $this->dashes, $this->dashPhase);
    }

    public function withJoin(DrawLineJoin $join): self
    {
        return new self($this->thickness, $this->cap, $join, $this->miterLimit, $this->dashes, $this->dashPhase);
    }

    public function withMiterLimit(float $limit): self
    {
        return new self($this->thickness, $this->cap, $this->join, $limit, $this->dashes, $this->dashPhase);
    }

    /**
     * Return a copy with the given dash on/off pattern and optional phase. Empty $dashes = solid line.
     *
     * @param float[] $dashes on/off lengths
     */
    public function withDashed(array $dashes, float $phase = 0.0): self
    {
        return new self($this->thickness, $this->cap, $this->join, $this->miterLimit, $dashes, $phase);
    }

    /** @internal */
    public function toCData(): \FFI\CData
    {
        if ($this->pointer !== null) {
            return $this->pointer;
        }

        $ffi = Ffi::get();
        $sp = $ffi->new('uiDrawStrokeParams'); // zero-initialized by FFI
        $sp->Cap = $this->cap->value;
        $sp->Join = $this->join->value;
        $sp->Thickness = $this->thickness;
        $sp->MiterLimit = $this->miterLimit;
        $sp->DashPhase = $this->dashPhase;

        if ($this->dashes !== []) {
            $n = \count($this->dashes);
            $array = $ffi->new("double[{$n}]");
            foreach ($this->dashes as $i => $d) {
                $array[$i] = $d;
            }
            $sp->Dashes = \FFI::addr($array[0]);
            $sp->NumDashes = $n;
            $this->dashArray = $array; // keep alive past addr()
        }

        $this->cdata = $sp;
        $this->pointer = \FFI::addr($sp);

        return $this->pointer;
    }
}
