<?php

declare(strict_types=1);

namespace Libui\Draw;

use Libui\Color;
use Libui\Ffi;
use Libui\Generated\Enum\DrawFillMode;
use Libui\Generated\Enum\DrawTextAlign;
use Libui\Text\Attribute;
use Libui\Text\AttributedString;
use Libui\Text\FontDescriptor;
use Libui\Text\TextLayout;

/**
 * The drawing surface handed to an area's draw handler. Wraps a uiDrawContext*;
 * only valid for the duration of that single draw call.
 */
final class DrawContext
{
    /** Native draw contexts cannot be duplicated by PHP object cloning. */
    private function __clone(): void {}

    private bool $active = true;
    private int $saveDepth = 0;

    public function __construct(
        private readonly \FFI\CData $ctx,
    ) {}

    /** Native draw contexts expire as soon as the Area draw callback returns. @internal */
    public function invalidate(): void
    {
        try {
            while ($this->active && $this->saveDepth > 0) {
                Ffi::get()->uiDrawRestore($this->ctx);
                --$this->saveDepth;
            }
        } finally {
            $this->active = false;
        }
    }

    private function handle(): \FFI\CData
    {
        if (! $this->active) {
            throw new \LogicException('The draw context is only valid during its draw callback.');
        }
        return $this->ctx;
    }

    public function fill(Path $path, Brush|Color $paint): void
    {
        // Retain the coerced Brush in a local variable so its uiDrawBrush CData
        // stays alive for the duration of the native uiDrawFill call.
        $resolved = self::brush($paint);
        Ffi::get()->uiDrawFill($this->handle(), $path->drawingHandle(), $resolved->toCData());
    }

    public function stroke(Path $path, Brush|Color $paint, StrokeParams $stroke): void
    {
        $resolved = self::brush($paint);
        Ffi::get()->uiDrawStroke(
            $this->handle(),
            $path->drawingHandle(),
            $resolved->toCData(),
            $stroke->toCData(),
        );
    }

    /**
     * Build a path with $build, fill it, and free it — no manual end()/free().
     *
     *   $ctx->fillPath(Brush::rgb(0x0F172A), fn (Path $p) => $p->rect(0, 0, $w, $h));
     */
    public function fillPath(Brush|Color $paint, callable $build, DrawFillMode $fillMode = DrawFillMode::Winding): void
    {
        $path = new Path($fillMode);
        try {
            $build($path);
            $path->end();
            $this->fill($path, $paint);
        } finally {
            $path->free();
        }
    }

    /** Build a path with $build, stroke it, and free it. */
    public function strokePath(
        Brush|Color $paint,
        StrokeParams $stroke,
        callable $build,
        DrawFillMode $fillMode = DrawFillMode::Winding,
    ): void {
        $path = new Path($fillMode);
        try {
            $build($path);
            $path->end();
            $this->stroke($path, $paint, $stroke);
        } finally {
            $path->free();
        }
    }

    /** Coerce a paint argument to a Brush (Color -> solid Brush). */
    private static function brush(Brush|Color $paint): Brush
    {
        return $paint instanceof Brush ? $paint : Brush::color($paint);
    }

    public function fillRect(float $x, float $y, float $width, float $height, Brush|Color $paint): void
    {
        $this->fillPath($paint, static fn (Path $p) => $p->rect($x, $y, $width, $height));
    }

    public function strokeRect(float $x, float $y, float $width, float $height, Brush|Color $paint, ?StrokeParams $stroke = null): void
    {
        $this->strokePath(
            $paint,
            $stroke ?? StrokeParams::solid(1.0),
            static fn (Path $p) => $p->rect($x, $y, $width, $height),
        );
    }

    public function fillRoundedRect(float $x, float $y, float $width, float $height, float $radius, Brush|Color $paint): void
    {
        $this->fillPath($paint, static fn (Path $p) => $p->roundedRect($x, $y, $width, $height, $radius));
    }

    public function strokeRoundedRect(float $x, float $y, float $width, float $height, float $radius, Brush|Color $paint, ?StrokeParams $stroke = null): void
    {
        $this->strokePath(
            $paint,
            $stroke ?? StrokeParams::solid(1.0),
            static fn (Path $p) => $p->roundedRect($x, $y, $width, $height, $radius),
        );
    }

    public function fillCircle(float $cx, float $cy, float $radius, Brush|Color $paint): void
    {
        $this->fillPath($paint, static fn (Path $p) => $p->circle($cx, $cy, $radius));
    }

    public function strokeCircle(float $cx, float $cy, float $radius, Brush|Color $paint, ?StrokeParams $stroke = null): void
    {
        $this->strokePath(
            $paint,
            $stroke ?? StrokeParams::solid(1.0),
            static fn (Path $p) => $p->circle($cx, $cy, $radius),
        );
    }

    public function drawLine(float $x0, float $y0, float $x1, float $y1, Brush|Color $paint, ?StrokeParams $stroke = null): void
    {
        $this->strokePath(
            $paint,
            $stroke ?? StrokeParams::solid(1.0),
            static fn (Path $p) => $p->line($x0, $y0, $x1, $y1),
        );
    }

    /** Push the current clip/transform state onto libui's stack. */
    public function save(): void
    {
        Ffi::get()->uiDrawSave($this->handle());
        ++$this->saveDepth;
    }

    /** Pop the most recently saved clip/transform state. */
    public function restore(): void
    {
        $handle = $this->handle();
        if ($this->saveDepth === 0) {
            throw new \LogicException('Cannot restore draw state without a matching save().');
        }
        --$this->saveDepth;
        Ffi::get()->uiDrawRestore($handle);
    }

    /** Intersect the current clip region with the given path. */
    public function clip(Path $path): void
    {
        Ffi::get()->uiDrawClip($this->handle(), $path->drawingHandle());
    }

    /** Compose the given affine transform onto the current matrix. */
    public function transform(Matrix $matrix): void
    {
        Ffi::get()->uiDrawTransform($this->handle(), $matrix->toCData());
    }

    /** Draw a laid-out text block with its top-left corner at ($x, $y). */
    public function drawText(TextLayout $layout, float $x, float $y): void
    {
        Ffi::get()->uiDrawText($this->handle(), $layout->handle(), $x, $y);
    }

    /**
     * Convenience for the common case: draw a single string in one color and
     * font at ($x, $y) — no manual AttributedString / TextLayout dance.
     *
     * Pass $width to wrap/align within a box (needed for Center/Right alignment);
     * leave it null for an un-wrapped single line.
     *
     * @param Color|array{float,float,float}|array{float,float,float,float} $color
     */
    public function drawString(
        string $text,
        FontDescriptor $font,
        Color|array $color,
        float $x,
        float $y,
        ?float $width = null,
        DrawTextAlign $align = DrawTextAlign::Left,
    ): void {
        $string = new AttributedString();
        $layout = null;
        try {
            $string->append($text, Attribute::color(Color::from($color)));
            $layout = new TextLayout($string, $font, $width ?? 1.0e6, $align);
            $this->drawText($layout, $x, $y);
        } finally {
            $layout?->free();
            $string->free();
        }
    }
}
