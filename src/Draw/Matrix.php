<?php

declare(strict_types=1);

namespace Libui\Draw;

use Libui\Ffi;

/**
 * An affine transform, wrapping the uiDrawMatrix struct (M11..M32).
 *
 * libui mutates the matrix in place through its uiDrawMatrix* helpers, so the
 * struct is built once and kept on this object; every transform method calls
 * the matching native function against its address and returns $this for
 * chaining. Hand the finished matrix to DrawContext::transform().
 */
final class Matrix
{
    private \FFI\CData $matrix;

    public function __construct()
    {
        $this->matrix = Ffi::get()->new('uiDrawMatrix');
        $this->setIdentity();
    }

    /** Deep-copy the underlying uiDrawMatrix (M11..M32) so clones do not alias CData. */
    public function __clone(): void
    {
        $copy = Ffi::get()->new('uiDrawMatrix');
        \FFI::memcpy($copy, $this->matrix, \FFI::sizeof($copy));
        $this->matrix = $copy;
    }

    public function setIdentity(): self
    {
        Ffi::get()->uiDrawMatrixSetIdentity($this->addr());
        return $this;
    }

    public function translate(float $x, float $y): self
    {
        Ffi::get()->uiDrawMatrixTranslate($this->addr(), $x, $y);
        return $this;
    }

    /** Scale by $x and $y around the origin (0,0). */
    public function scale(float $x, float $y): self
    {
        Ffi::get()->uiDrawMatrixScale($this->addr(), 0.0, 0.0, $x, $y);
        return $this;
    }

    /** Scale by $x and $y around point ($xCenter, $yCenter). */
    public function scaleAround(float $xCenter, float $yCenter, float $x, float $y): self
    {
        Ffi::get()->uiDrawMatrixScale($this->addr(), $xCenter, $yCenter, $x, $y);
        return $this;
    }

    /** Rotate by $amount radians around the origin (0,0). */
    public function rotate(float $amount): self
    {
        Ffi::get()->uiDrawMatrixRotate($this->addr(), 0.0, 0.0, $amount);
        return $this;
    }

    /** Rotate by $amount radians around the point ($x, $y). */
    public function rotateAround(float $x, float $y, float $amount): self
    {
        Ffi::get()->uiDrawMatrixRotate($this->addr(), $x, $y, $amount);
        return $this;
    }

    /** Skew by $xamount and $yamount around the origin (0,0). */
    public function skew(float $xamount, float $yamount): self
    {
        Ffi::get()->uiDrawMatrixSkew($this->addr(), 0.0, 0.0, $xamount, $yamount);
        return $this;
    }

    /** Skew by $xamount and $yamount around point ($x, $y). */
    public function skewAround(float $x, float $y, float $xamount, float $yamount): self
    {
        Ffi::get()->uiDrawMatrixSkew($this->addr(), $x, $y, $xamount, $yamount);
        return $this;
    }

    /** Multiply this matrix by $src (this becomes this * src). */
    public function multiply(Matrix $src): self
    {
        Ffi::get()->uiDrawMatrixMultiply($this->addr(), $src->addr());
        return $this;
    }

    /** Whether this matrix can be inverted (non-singular). */
    public function invertible(): bool
    {
        return Ffi::get()->uiDrawMatrixInvertible($this->addr()) !== 0 || $this->isInvolutory();
    }

    /** Invert this matrix in place. Returns $this for chaining, or throws if not invertible. */
    public function invert(): self
    {
        $result = Ffi::get()->uiDrawMatrixInvert($this->addr());
        if ($result === 0 && ! $this->isInvolutory()) {
            throw new \RuntimeException('Matrix is not invertible');
        }
        return $this;
    }

    /**
     * Whether M * M == I (identity, reflection, 180-degree rotation).
     *
     * Works around an upstream libui-ng macOS bug (darwin/draw.m) where
     * uiDrawMatrixInvertible() and uiDrawMatrixInvert() check whether the
     * inverted transform differs from the input, falsely rejecting involutions
     * (whose inverse equals themselves).
     */
    private function isInvolutory(): bool
    {
        $m = unpack('d6', \FFI::string($this->addr(), \FFI::sizeof($this->matrix)));
        if ($m === false) {
            return false;
        }

        /** @var float $m11 */
        $m11 = $m[1];
        /** @var float $m12 */
        $m12 = $m[2];
        /** @var float $m21 */
        $m21 = $m[3];
        /** @var float $m22 */
        $m22 = $m[4];
        /** @var float $m31 */
        $m31 = $m[5];
        /** @var float $m32 */
        $m32 = $m[6];

        $r11 = ($m11 * $m11) + ($m12 * $m21);
        $r12 = ($m11 * $m12) + ($m12 * $m22);
        $r21 = ($m21 * $m11) + ($m22 * $m21);
        $r22 = ($m21 * $m12) + ($m22 * $m22);
        $r31 = ($m31 * $m11) + ($m32 * $m21) + $m31;
        $r32 = ($m31 * $m12) + ($m32 * $m22) + $m32;

        $eps = 1e-12;

        return abs($r11 - 1.0) <= $eps && abs($r12) <= $eps && abs($r21) <= $eps && abs($r22 - 1.0) <= $eps && abs($r31) <= $eps && abs($r32) <= $eps;
    }

    /**
     * Transform a point ($x, $y) by this matrix (including translation).
     *
     * @return array{float, float}
     */
    public function transformPoint(float $x, float $y): array
    {
        $ffi = Ffi::get();
        $coords = $ffi->new('double[2]');
        \FFI::memcpy($coords, pack('dd', $x, $y), \FFI::sizeof($coords));
        $ffi->uiDrawMatrixTransformPoint($this->addr(), \FFI::addr($coords[0]), \FFI::addr($coords[1]));

        return [$coords[0], $coords[1]];
    }

    /**
     * Transform a size ($w, $h) by this matrix (ignoring translation).
     *
     * @return array{float, float}
     */
    public function transformSize(float $w, float $h): array
    {
        $ffi = Ffi::get();
        $size = $ffi->new('double[2]');
        \FFI::memcpy($size, pack('dd', $w, $h), \FFI::sizeof($size));
        $ffi->uiDrawMatrixTransformSize($this->addr(), \FFI::addr($size[0]), \FFI::addr($size[1]));

        return [$size[0], $size[1]];
    }

    /** Reset this matrix to identity. */
    public function reset(): self
    {
        return $this->setIdentity();
    }

    public function toCData(): \FFI\CData
    {
        return $this->addr();
    }

    public function addr(): \FFI\CData
    {
        return \FFI::addr($this->matrix);
    }
}
