<?php

declare(strict_types=1);

namespace Libui\Tests;

use Libui\AreaDelegate;
use Libui\Color;
use Libui\Draw\Brush;
use Libui\Draw\DrawContext;
use Libui\Draw\Matrix;
use Libui\Draw\Params\AreaDrawParams;
use Libui\Draw\Params\AreaMouseEvent;
use Libui\Draw\Path;
use Libui\Draw\Stop;
use Libui\Draw\StrokeParams;
use Libui\Ffi;
use Libui\Generated\Enum\DrawBrushType;
use Libui\Generated\Enum\DrawFillMode;
use Libui\Generated\Enum\DrawLineCap;
use Libui\Generated\Enum\DrawLineJoin;
use Libui\Generated\Flags\Modifiers;
use Libui\Text\AttributedString;
use Libui\Text\FontDescriptor;
use Libui\Text\TextLayout;

/**
 * Tests for the drawing subsystem (Path, Brush, StrokeParams, Matrix).
 * These classes are used within Area handlers for custom 2D drawing.
 */
final class DrawTest extends LibuiTestCase
{
    // ========================================================================
    // PATH TESTS
    // ========================================================================

    public function testPathConstructsWithDefaultFillMode(): void
    {
        $path = new Path();
        $this->assertInstanceOf(Path::class, $path);
    }

    public function testPathConstructsWithWindingFillMode(): void
    {
        $path = new Path(DrawFillMode::Winding);
        $this->assertInstanceOf(Path::class, $path);
    }

    public function testPathConstructsWithAlternateFillMode(): void
    {
        $path = new Path(DrawFillMode::Alternate);
        $this->assertInstanceOf(Path::class, $path);
    }

    public function testPathHandleReturnsFfiCData(): void
    {
        $path = new Path();
        $handle = $path->handle();

        $this->assertInstanceOf(\FFI\CData::class, $handle);
        $this->assertFalse(\FFI::isNull($handle));
    }

    public function testPathNewFigure(): void
    {
        $path = new Path();
        $result = $path->newFigure(10.0, 20.0);

        $this->assertSame($path, $result);
    }

    public function testPathNewFigureChaining(): void
    {
        $path = new Path();
        $result = $path->newFigure(0.0, 0.0)->newFigure(10.0, 10.0);

        $this->assertSame($path, $result);
    }

    public function testPathLineTo(): void
    {
        $path = new Path();
        $path->newFigure(0.0, 0.0);
        $result = $path->lineTo(100.0, 100.0);

        $this->assertSame($path, $result);
    }

    public function testPathCloseFigure(): void
    {
        $path = new Path();
        $path->newFigure(0.0, 0.0);
        $path->lineTo(100.0, 0.0);
        $path->lineTo(100.0, 100.0);

        $result = $path->closeFigure();

        $this->assertSame($path, $result);
    }

    public function testPathAddRectangle(): void
    {
        $path = new Path();
        $result = $path->addRectangle(0.0, 0.0, 100.0, 50.0);

        $this->assertSame($path, $result);
    }

    public function testPathEnd(): void
    {
        $path = new Path();
        $path->newFigure(0.0, 0.0);
        $path->lineTo(100.0, 100.0);

        // end() finalizes the path
        $this->assertSame($path, $path->end());
        $this->assertFalse(\FFI::isNull($path->drawingHandle()));
    }

    public function testPathFree(): void
    {
        $path = new Path();
        $path->newFigure(0.0, 0.0);
        $path->end();

        $path->free();

        $this->expectException(\LogicException::class);
        $path->handle();
    }

    public function testPathArc(): void
    {
        $path = new Path();
        $result = $path->arc(0.0, 0.0, 50.0, 0.0, 3.14);

        $this->assertSame($path, $result);
    }

    public function testPathBezierTo(): void
    {
        $path = new Path();
        $path->newFigure(0.0, 0.0);
        $result = $path->bezierTo(100.0, 100.0, 150.0, 50.0, 200.0, 200.0);

        $this->assertSame($path, $result);
    }

    // ========================================================================
    // BRUSH TESTS
    // ========================================================================

    public function testBrushSolid(): void
    {
        $brush = Brush::solid(1.0, 0.5, 0.25, 1.0);
        $this->assertInstanceOf(Brush::class, $brush);
    }

    public function testBrushSolidWithDefaultAlpha(): void
    {
        $brush = Brush::solid(1.0, 0.5, 0.25);
        $this->assertInstanceOf(Brush::class, $brush);
    }

    public function testBrushRgb(): void
    {
        $brush = Brush::rgb(0xFF_0000); // Red
        $this->assertInstanceOf(Brush::class, $brush);
    }

    public function testBrushRgbWithAlpha(): void
    {
        $brush = Brush::rgb(0x00_FF00, 0.5); // Green with 50% opacity
        $this->assertInstanceOf(Brush::class, $brush);
    }

    public function testBrushLinearGradient(): void
    {
        $stops = [
            [0.0, 1.0, 0.0, 0.0, 1.0], // Red at position 0
            [1.0, 0.0, 1.0, 0.0, 1.0], // Blue at position 1
        ];

        $brush = Brush::linearGradient(0.0, 0.0, 100.0, 100.0, $stops);
        $this->assertInstanceOf(Brush::class, $brush);
    }

    public function testBrushRadialGradient(): void
    {
        $stops = [
            [0.0, 1.0, 1.0, 1.0, 1.0], // White at center
            [1.0, 0.0, 0.0, 0.0, 1.0], // Black at edge
        ];

        $brush = Brush::radialGradient(50.0, 50.0, 100.0, $stops);
        $this->assertInstanceOf(Brush::class, $brush);
    }

    public function testBrushLinearGradientMarshalsGeometryAndStops(): void
    {
        // Hold the Brush: toCData() retains the struct + stops array on the
        // instance, so the returned pointer is only valid while the Brush lives.
        $brush = Brush::linearGradient(1.0, 2.0, 3.0, 4.0, [
            [0.0, 1.0, 0.0, 0.0, 1.0],
            [1.0, 0.0, 0.0, 1.0, 1.0],
        ]);
        $cdata = $brush->toCData();

        $this->assertSame(DrawBrushType::LinearGradient->value, $cdata->Type);
        $this->assertEqualsWithDelta(1.0, $cdata->X0, 1e-9);
        $this->assertEqualsWithDelta(2.0, $cdata->Y0, 1e-9);
        $this->assertEqualsWithDelta(3.0, $cdata->X1, 1e-9);
        $this->assertEqualsWithDelta(4.0, $cdata->Y1, 1e-9);
        $this->assertSame(2, $cdata->NumStops);
        $this->assertFalse(\FFI::isNull($cdata->Stops));
    }

    public function testBrushRadialGradientMarshalsOuterRadius(): void
    {
        $brush = Brush::radialGradient(5.0, 6.0, 7.0, [
            [0.0, 1.0, 1.0, 1.0, 1.0],
            [1.0, 0.0, 0.0, 0.0, 1.0],
        ]);
        $cdata = $brush->toCData();

        $this->assertSame(DrawBrushType::RadialGradient->value, $cdata->Type);
        $this->assertEqualsWithDelta(7.0, $cdata->OuterRadius, 1e-9);
        $this->assertSame(2, $cdata->NumStops);
    }

    public function testBrushSolidHasNoGradientStops(): void
    {
        // A solid brush passes no gradient (null default) and no stops; toCData()
        // must skip the gradient/stops marshalling entirely.
        $brush = Brush::solid(1.0, 0.5, 0.25, 1.0);
        $cdata = $brush->toCData();

        $this->assertSame(DrawBrushType::Solid->value, $cdata->Type);
        $this->assertSame(0, $cdata->NumStops);
        $this->assertTrue(\FFI::isNull($cdata->Stops));
    }

    public function testBrushToCData(): void
    {
        $brush = Brush::solid(1.0, 0.5, 0.25, 1.0);
        $cdata = $brush->toCData();

        $this->assertInstanceOf(\FFI\CData::class, $cdata);
        $this->assertFalse(\FFI::isNull($cdata));
    }

    public function testBrushColorMarshalsColorChannels(): void
    {
        // Hold the Brush: toCData() retains the struct on the instance, so the
        // returned pointer is only valid while the Brush is alive.
        $brush = Brush::color(Color::rgb(0x80_4020, 0.5));
        $cdata = $brush->toCData();

        $this->assertEqualsWithDelta(0x80 / 255, $cdata->R, 1e-9);
        $this->assertEqualsWithDelta(0x40 / 255, $cdata->G, 1e-9);
        $this->assertEqualsWithDelta(0x20 / 255, $cdata->B, 1e-9);
        $this->assertEqualsWithDelta(0.5, $cdata->A, 1e-9);
        $this->assertSame(DrawBrushType::Solid->value, $cdata->Type);
    }

    public function testBrushRgbEqualsBrushFromColor(): void
    {
        $rgbBrush = Brush::rgb(0x12_3456);
        $colorBrush = Brush::color(Color::rgb(0x12_3456));
        $viaRgb = $rgbBrush->toCData();
        $viaColor = $colorBrush->toCData();

        $this->assertSame($viaRgb->R, $viaColor->R);
        $this->assertSame($viaRgb->G, $viaColor->G);
        $this->assertSame($viaRgb->B, $viaColor->B);
        $this->assertSame($viaRgb->A, $viaColor->A);
    }

    // ========================================================================
    // STROKE PARAMS TESTS
    // ========================================================================

    public function testStrokeParamsConstructsWithDefaults(): void
    {
        $params = new StrokeParams();
        $this->assertInstanceOf(StrokeParams::class, $params);
    }

    public function testStrokeParamsWithAllOptions(): void
    {
        $params = new StrokeParams(
            cap: DrawLineCap::Round,
            join: DrawLineJoin::Round,
            thickness: 2.5,
            miterLimit: 10.0,
            dashes: [5.0, 5.0],
            dashPhase: 0.0,
        );

        $this->assertInstanceOf(StrokeParams::class, $params);
    }

    public function testStrokeParamsToCData(): void
    {
        $params = new StrokeParams();
        $cdata = $params->toCData();

        $this->assertInstanceOf(\FFI\CData::class, $cdata);
        $this->assertFalse(\FFI::isNull($cdata));
    }

    public function testStrokeParamsWithDashes(): void
    {
        $params = new StrokeParams(dashes: [5.0, 2.5, 5.0, 2.5]);
        $this->assertInstanceOf(StrokeParams::class, $params);
    }

    public function testStrokeParamsWithThickness(): void
    {
        $params = new StrokeParams(thickness: 5.0);
        $this->assertInstanceOf(StrokeParams::class, $params);
    }

    // ========================================================================
    // MATRIX TESTS
    // ========================================================================

    public function testMatrixConstructsIdentity(): void
    {
        $matrix = new Matrix();
        $this->assertInstanceOf(Matrix::class, $matrix);
    }

    public function testMatrixToCData(): void
    {
        $matrix = new Matrix();
        $cdata = $matrix->toCData();

        $this->assertInstanceOf(\FFI\CData::class, $cdata);
        $this->assertFalse(\FFI::isNull($cdata));
    }

    public function testMatrixTranslate(): void
    {
        $matrix = new Matrix();
        $result = $matrix->translate(10.0, 20.0);

        $this->assertSame($matrix, $result);
    }

    public function testMatrixScale(): void
    {
        $matrix = new Matrix();
        $result = $matrix->scale(2.0, 2.0);

        $this->assertSame($matrix, $result);
    }

    public function testMatrixRotate(): void
    {
        $matrix = new Matrix();
        $result = $matrix->rotate(45.0); // 45 degrees

        $this->assertSame($matrix, $result);
    }

    public function testMatrixSkew(): void
    {
        $matrix = new Matrix();
        $result = $matrix->skew(10.0, 20.0);

        $this->assertSame($matrix, $result);
    }

    public function testMatrixMultiply(): void
    {
        $matrix1 = new Matrix();
        $matrix1->translate(10.0, 20.0);

        $matrix2 = new Matrix();
        $matrix2->rotate(45.0);

        $result = $matrix1->multiply($matrix2);

        $this->assertSame($matrix1, $result);
    }

    public function testMatrixInvert(): void
    {
        $matrix = new Matrix();
        $matrix->translate(10.0, 20.0);

        $result = $matrix->invert();

        $this->assertSame($matrix, $result);
    }

    public function testMatrixChaining(): void
    {
        $matrix = new Matrix();
        $result = $matrix
            ->translate(10.0, 20.0)
            ->rotate(45.0)
            ->scale(2.0, 2.0);

        $this->assertSame($matrix, $result);
    }

    // ========================================================================
    // ENUM COVERAGE FOR DRAWING
    // ========================================================================

    public function testDrawBrushTypeValues(): void
    {
        $this->assertSame(0, DrawBrushType::Solid->value);
        $this->assertSame(1, DrawBrushType::LinearGradient->value);
        $this->assertSame(2, DrawBrushType::RadialGradient->value);
        $this->assertSame(3, DrawBrushType::Image->value);
    }

    public function testDrawFillModeValues(): void
    {
        $this->assertSame(0, DrawFillMode::Winding->value);
        $this->assertSame(1, DrawFillMode::Alternate->value);
    }

    public function testDrawLineCapValues(): void
    {
        $this->assertSame(0, DrawLineCap::Flat->value);
        $this->assertSame(1, DrawLineCap::Round->value);
        $this->assertSame(2, DrawLineCap::Square->value);
    }

    public function testDrawLineJoinValues(): void
    {
        $this->assertSame(0, DrawLineJoin::Miter->value);
        $this->assertSame(1, DrawLineJoin::Round->value);
        $this->assertSame(2, DrawLineJoin::Bevel->value);
    }

    // ========================================================================
    // COMPLEX PATH BUILDING TESTS
    // ========================================================================

    public function testPathComplexShape(): void
    {
        $path = new Path();

        // Draw a star-like shape
        $result = $path
            ->newFigure(50.0, 0.0)
            ->lineTo(61.8, 38.2)
            ->lineTo(90.9, 38.2)
            ->lineTo(68.2, 61.8)
            ->lineTo(79.4, 90.9)
            ->lineTo(50.0, 72.7)
            ->lineTo(20.6, 90.9)
            ->lineTo(31.8, 61.8)
            ->lineTo(9.1, 38.2)
            ->lineTo(38.2, 38.2)
            ->closeFigure()
            ->end();

        $this->assertSame($path, $result);
        $this->assertFalse(\FFI::isNull($path->drawingHandle()));
    }

    public function testPathWithArcs(): void
    {
        $path = new Path();

        // Draw a circle using arcs
        $path->newFigure(50.0, 50.0);
        $path->arc(0.0, 0.0, 100.0, 0.0, 2 * M_PI);
        $path->closeFigure();

        $this->assertSame($path, $path->end());
        $this->assertFalse(\FFI::isNull($path->drawingHandle()));
    }

    public function testPathWithBezierCurves(): void
    {
        $path = new Path();

        $path->newFigure(0.0, 0.0);
        $path->lineTo(50.0, 0.0);
        $path->bezierTo(100.0, 0.0, 100.0, 50.0, 100.0, 100.0);
        $path->lineTo(0.0, 100.0);
        $path->closeFigure();

        $this->assertSame($path, $path->end());
        $this->assertFalse(\FFI::isNull($path->drawingHandle()));
    }

    // ========================================================================
    // BRUSH FACTORY TESTS
    // ========================================================================

    public function testBrushFactoriesReturnDistinctInstances(): void
    {
        $brush1 = Brush::solid(1.0, 0.0, 0.0, 1.0);
        $brush2 = Brush::solid(0.0, 1.0, 0.0, 1.0);

        $this->assertNotSame($brush1, $brush2);
    }

    public function testBrushLinearGradientWithMultipleStops(): void
    {
        $stops = [
            [0.0, 1.0, 0.0, 0.0, 1.0], // Red
            [0.5, 0.0, 1.0, 0.0, 1.0], // Green
            [1.0, 0.0, 0.0, 1.0, 1.0], // Blue
        ];

        $brush = Brush::linearGradient(0.0, 0.0, 100.0, 0.0, $stops);
        $this->assertInstanceOf(Brush::class, $brush);
    }

    public function testBrushRadialGradientWithMultipleStops(): void
    {
        $stops = [
            [0.0, 1.0, 1.0, 1.0, 1.0], // White at center
            [0.5, 0.5, 0.5, 0.5, 1.0], // Gray in middle
            [1.0, 0.0, 0.0, 0.0, 1.0], // Black at edge
        ];

        $brush = Brush::radialGradient(50.0, 50.0, 50.0, $stops);
        $this->assertInstanceOf(Brush::class, $brush);
    }

    // ========================================================================
    // MATRIX TRANSFORMATION TESTS
    // ========================================================================

    public function testMatrixIdentityToCData(): void
    {
        $matrix = new Matrix();
        $cdata = $matrix->toCData();

        $this->assertInstanceOf(\FFI\CData::class, $cdata);
    }

    public function testMatrixCombinedTransformations(): void
    {
        $matrix = new Matrix();

        // Apply multiple transformations
        $matrix
            ->translate(10.0, 20.0)
            ->rotate(30.0)
            ->scale(1.5, 1.5)
            ->skew(5.0, 10.0);

        $cdata = $matrix->toCData();
        $this->assertInstanceOf(\FFI\CData::class, $cdata);
    }

    public function testMatrixReset(): void
    {
        $matrix = new Matrix();
        $matrix->translate(10.0, 20.0);
        $matrix->rotate(45.0);

        // Reset to identity
        $matrix->reset();

        $cdata = $matrix->toCData();
        $this->assertInstanceOf(\FFI\CData::class, $cdata);
    }

    // ========================================================================
    // STOP TESTS
    // ========================================================================

    public function testStopAtStoresPosAndColor(): void
    {
        $color = Color::rgb(0x31_2B90);
        $stop = Stop::at(0.25, $color);

        $this->assertSame(0.25, $stop->pos);
        $this->assertSame($color, $stop->color);
    }

    public function testStopToArrayMatchesTupleForm(): void
    {
        $stop = Stop::at(0.25, Color::rgb255(49, 43, 144, 0.5));

        $this->assertEqualsWithDelta(
            [0.25, 49 / 255, 43 / 255, 144 / 255, 0.5],
            $stop->toArray(),
            1e-9,
        );
    }

    // ========================================================================
    // BRUSH GRADIENT OVERLOAD TESTS
    // ========================================================================

    public function testLinearGradientAcceptsStopObjects(): void
    {
        $brush = Brush::linearGradient(0.0, 0.0, 0.0, 200.0, [
            Stop::at(0.0, Color::rgb(0x31_2B90)),
            Stop::at(1.0, Color::rgb(0x0F_172A)),
        ]);
        $cdata = $brush->toCData();

        $this->assertSame(2, $cdata->NumStops);
        $this->assertSame(0.0, $cdata->Stops[0]->Pos);
        $this->assertSame(1.0, $cdata->Stops[1]->Pos);
        $this->assertEqualsWithDelta(0x31 / 255, $cdata->Stops[0]->R, 1e-9);
        $this->assertEqualsWithDelta(0x0F / 255, $cdata->Stops[1]->R, 1e-9);
    }

    public function testLinearGradientStillAcceptsTuples(): void
    {
        $brush = Brush::linearGradient(0.0, 0.0, 100.0, 100.0, [
            [0.0, 1.0, 0.0, 0.0, 1.0],
            [1.0, 0.0, 0.0, 1.0, 1.0],
        ]);
        $cdata = $brush->toCData();

        $this->assertSame(2, $cdata->NumStops);
        $this->assertSame(0.0, $cdata->Stops[0]->Pos);
        $this->assertSame(1.0, $cdata->Stops[0]->R);
        $this->assertSame(1.0, $cdata->Stops[1]->Pos);
        $this->assertSame(1.0, $cdata->Stops[1]->B);
    }

    public function testRadialGradientAcceptsStopObjects(): void
    {
        $brush = Brush::radialGradient(50.0, 50.0, 100.0, [
            Stop::at(0.0, Color::white()),
            Stop::at(1.0, Color::black()),
        ]);
        $cdata = $brush->toCData();

        $this->assertSame(2, $cdata->NumStops);
        $this->assertSame(100.0, $cdata->OuterRadius);
        $this->assertSame(1.0, $cdata->Stops[0]->R);
        $this->assertSame(0.0, $cdata->Stops[1]->R);
    }

    public function testGradientMixedStopAndTupleArray(): void
    {
        $brush = Brush::linearGradient(0.0, 0.0, 0.0, 200.0, [
            Stop::at(0.0, Color::rgb(0xFF_0000)),
            [1.0, 0.0, 0.0, 1.0, 1.0],
        ]);
        $cdata = $brush->toCData();

        $this->assertSame(2, $cdata->NumStops);
        $this->assertSame(1.0, $cdata->Stops[0]->R);
        $this->assertSame(1.0, $cdata->Stops[1]->B);
    }

    public function testGradientStopsArrayRetainedAfterToCData(): void
    {
        $brush = Brush::linearGradient(0.0, 0.0, 0.0, 200.0, [
            Stop::at(0.0, Color::rgb(0x31_2B90)),
            Stop::at(1.0, Color::rgb(0x0F_172A)),
        ]);
        $cdata = $brush->toCData();

        // Read again after the call: the CData (and stops array) is kept alive.
        $this->assertSame(1.0, $cdata->Stops[1]->Pos);
    }

    // ========================================================================
    // STROKE PARAMS BUILDER TESTS
    // ========================================================================

    public function testStrokeParamsFluentBuilder(): void
    {
        $params = StrokeParams::solid(2.0)
            ->cap(DrawLineCap::Round)
            ->join(DrawLineJoin::Round)
            ->miterLimit(4.0)
            ->dashed([3.0, 2.0], 1.0);
        $cdata = $params->toCData();

        $this->assertSame(DrawLineCap::Round->value, $cdata->Cap);
        $this->assertSame(DrawLineJoin::Round->value, $cdata->Join);
        $this->assertSame(2.0, $cdata->Thickness);
        $this->assertSame(4.0, $cdata->MiterLimit);
        $this->assertSame(1.0, $cdata->DashPhase);
        $this->assertSame(2, $cdata->NumDashes);
    }

    public function testStrokeParamsThicknessReturnsSelf(): void
    {
        $params = new StrokeParams();
        $result = $params->thickness(5.0);

        $this->assertSame($params, $result);
        $this->assertSame(5.0, $params->thickness);
    }

    public function testStrokeParamsDashedSetsDashesAndPhase(): void
    {
        $params = new StrokeParams()->dashed([4.0, 4.0], 2.0);
        $cdata = $params->toCData();

        $this->assertSame(2, $cdata->NumDashes);
        $this->assertSame(2.0, $cdata->DashPhase);
        $this->assertSame([4.0, 4.0], $params->dashes);
    }

    public function testStrokeParamsBuilderDoesNotBreakConstructor(): void
    {
        $params = new StrokeParams(
            cap: DrawLineCap::Square,
            join: DrawLineJoin::Bevel,
            thickness: 3.0,
        );

        $this->assertSame(3.0, $params->thickness);
        $this->assertSame(DrawLineCap::Square, $params->cap);
        $this->assertSame(DrawLineJoin::Bevel, $params->join);
    }

    // ========================================================================
    // PATH SUGAR TESTS
    // ========================================================================

    public function testPathLineCreatesFigure(): void
    {
        $path = new Path();
        $result = $path->line(0.0, 0.0, 100.0, 100.0);
        $path->end();

        $this->assertSame($path, $result);
    }

    public function testPathCircleBuildsClosedFigure(): void
    {
        $path = new Path();
        $result = $path->circle(50.0, 50.0, 25.0);
        $path->end();

        $this->assertSame($path, $result);
    }

    public function testPathEllipseBuilds(): void
    {
        $path = new Path();
        $result = $path->ellipse(50.0, 50.0, 40.0, 20.0);
        $path->end();

        $this->assertSame($path, $result);
    }

    public function testPathRoundedRectBuilds(): void
    {
        $path = new Path();
        $result = $path->roundedRect(0.0, 0.0, 100.0, 60.0, 10.0);
        $path->end();

        $this->assertSame($path, $result);
    }

    public function testPathRoundedRectClampsRadius(): void
    {
        $path = new Path();
        // Radius larger than half the smaller side; should clamp, not error.
        $result = $path->roundedRect(0.0, 0.0, 40.0, 20.0, 1000.0);
        $path->end();

        $this->assertSame($path, $result);
    }

    public function testPathQuadToBuilds(): void
    {
        $path = new Path();
        $path->newFigure(0.0, 0.0);
        $result = $path->quadTo(50.0, 100.0, 100.0, 0.0);
        $path->end();

        $this->assertSame($path, $result);
    }

    public function testPathQuadToThrowsWithoutCurrentPoint(): void
    {
        // No newFigure/lineTo first → the current point is undefined and exact
        // quadratic→cubic promotion is impossible, so it must throw rather than
        // silently draw the wrong curve.
        $path = new Path();

        $this->expectException(\LogicException::class);
        $path->quadTo(50.0, 100.0, 100.0, 0.0);
    }

    public function testPathBezierThroughBuilds(): void
    {
        $path = new Path();
        $result = $path->bezierThrough(0.0, 0.0, 25.0, 50.0, 75.0, 50.0, 100.0, 0.0);
        $path->end();

        $this->assertSame($path, $result);
    }

    public function testPathSugarChaining(): void
    {
        $path = new Path();
        $result = $path
            ->line(0.0, 0.0, 10.0, 10.0)
            ->circle(50.0, 50.0, 20.0)
            ->roundedRect(0.0, 0.0, 30.0, 30.0, 5.0);
        $path->end();

        $this->assertSame($path, $result);
    }

    // ========================================================================
    // DRAWCONTEXT PAINT COERCION (seam)
    // ========================================================================

    public function testDrawContextPaintCoercionColorToBrush(): void
    {
        // DrawContext::brush() simply delegates to Brush::color(); assert the
        // equivalence on the reachable seam.
        $color = Color::rgb(0x80_4020, 0.5);
        // Hold the Brush: toCData() retains the struct on the instance.
        $brush = Brush::color($color);
        $cdata = $brush->toCData();

        $this->assertSame(DrawBrushType::Solid->value, $cdata->Type);
        $this->assertEqualsWithDelta(0x80 / 255, $cdata->R, 1e-9);
        $this->assertEqualsWithDelta(0x40 / 255, $cdata->G, 1e-9);
        $this->assertEqualsWithDelta(0x20 / 255, $cdata->B, 1e-9);
        $this->assertEqualsWithDelta(0.5, $cdata->A, 1e-9);
    }

    // ========================================================================
    // AREA DELEGATE (no-area no-op; live cases in AreaDelegateTest)
    // ========================================================================

    public function testAreaDelegateRedrawNoAreaIsNoop(): void
    {
        $delegate = new class extends AreaDelegate {};

        $this->assertNull($delegate->area());
        $delegate->redraw(); // no Area bound yet; must be a silent no-op

        $this->assertNull($delegate->area());
    }

    // ========================================================================
    // BRUSH CACHING, STROKE PARAMS NORMALIZATION, MATRIX CLONE & TRANSFORMS
    // ========================================================================

    public function testBrushToCDataCachesPointerForSolidAndGradient(): void
    {
        $solid = Brush::rgb(0x31_2B90);
        $this->assertSame($solid->toCData(), $solid->toCData());

        $linear = Brush::linearGradient(0.0, 0.0, 100.0, 100.0, [
            Stop::at(0.0, Color::white()),
            Stop::at(1.0, Color::black()),
        ]);
        $first = $linear->toCData();
        $second = $linear->toCData();
        $this->assertSame($first, $second);
        // @phpstan-ignore property.notFound
        $this->assertSame(2, $second->NumStops);

        $radial = Brush::radialGradient(25.0, 25.0, 50.0, [
            Stop::at(0.0, Color::rgb(0xFF_0000)),
            Stop::at(1.0, Color::rgb(0x00_00FF)),
        ]);
        $this->assertSame($radial->toCData(), $radial->toCData());
    }

    public function testStrokeParamsNormalizesNonSequentialDashKeys(): void
    {
        $params = new StrokeParams(dashes: [2 => 6.0, 7 => 3.0, 10 => 1.5]);
        $cdata = $params->toCData();

        // @phpstan-ignore property.notFound
        $this->assertSame(3, $cdata->NumDashes);
        // @phpstan-ignore property.notFound
        $this->assertSame(6.0, $cdata->Dashes[0]);
        // @phpstan-ignore property.notFound
        $this->assertSame(3.0, $cdata->Dashes[1]);
        // @phpstan-ignore property.notFound
        $this->assertSame(1.5, $cdata->Dashes[2]);
    }

    public function testMatrixCloneDoesNotAliasCData(): void
    {
        $original = new Matrix()->translate(10.0, 20.0);
        $copy = clone $original;

        // Mutating the clone must not affect the original and vice versa.
        // libui composes transforms in row-vector order: T(10,20) * S(2,3) maps (x,y) -> ((x+10)*2, (y+20)*3).
        $copy->translate(100.0, 200.0);
        $original->scale(2.0, 3.0);

        [$ox, $oy] = $original->transformPoint(1.0, 1.0);
        [$cx, $cy] = $copy->transformPoint(1.0, 1.0);

        $this->assertEqualsWithDelta(22.0, $ox, 1e-9);
        $this->assertEqualsWithDelta(63.0, $oy, 1e-9);
        $this->assertEqualsWithDelta(111.0, $cx, 1e-9);
        $this->assertEqualsWithDelta(221.0, $cy, 1e-9);
    }

    public function testMatrixInvertibleAndTransformPointAndSize(): void
    {
        $matrix = new Matrix();
        $this->assertTrue($matrix->invertible());
        $this->assertSame($matrix, $matrix->invert());
        $this->assertEqualsWithDelta([3.0, 4.0], $matrix->transformPoint(3.0, 4.0), 1e-9);
        $this->assertEqualsWithDelta([3.0, 4.0], $matrix->transformSize(3.0, 4.0), 1e-9);

        // S(2, 3) then T(10, 20) maps (x, y) -> (2x + 10, 3y + 20).
        $matrix->scale(2.0, 3.0)->translate(10.0, 20.0);
        $this->assertTrue($matrix->invertible());
        $this->assertEqualsWithDelta([16.0, 32.0], $matrix->transformPoint(3.0, 4.0), 1e-9);
        // transformSize ignores translation and applies only the linear part.
        $this->assertEqualsWithDelta([6.0, 12.0], $matrix->transformSize(3.0, 4.0), 1e-9);

        // Involutions (reflection) are invertible too.
        $reflection = new Matrix()->scale(-1.0, 1.0);
        $this->assertTrue($reflection->invertible());

        $singular = new Matrix()->scale(0.0, 1.0);
        $this->assertFalse($singular->invertible());
    }

    public function testValueClassesAreReadonlyAndMouseEventChecksModifiers(): void
    {
        $this->assertTrue(new \ReflectionClass(Stop::class)->isReadOnly());
        $this->assertTrue(new \ReflectionClass(AreaDrawParams::class)->isReadOnly());
        $this->assertTrue(new \ReflectionClass(AreaMouseEvent::class)->isReadOnly());

        $mouse = new AreaMouseEvent(10.0, 20.0, 100.0, 100.0, 1, 0, 1, Modifiers::Ctrl | Modifiers::Alt, 1);
        $this->assertTrue($mouse->hasModifier(Modifiers::Ctrl));
        $this->assertTrue($mouse->hasModifier(Modifiers::Alt));
        $this->assertFalse($mouse->hasModifier(Modifiers::Shift));
        $this->assertFalse($mouse->hasModifier(Modifiers::Super));
    }

    public function testDrawContextAcceptsColorAndFreesTemporaryResourcesInFinally(): void
    {
        // Verify widened and new DrawContext signatures.
        foreach (['fill', 'stroke', 'fillPath', 'strokePath'] as $method) {
            $param = new \ReflectionMethod(DrawContext::class, $method)->getParameters();
            $paintParam = \in_array($method, ['fill', 'stroke'], true) ? $param[1] : $param[0];
            $type = $paintParam->getType();
            $this->assertInstanceOf(\ReflectionUnionType::class, $type);
            $names = array_map(static fn (\ReflectionNamedType $t): string => $t->getName(), $type->getTypes());
            $this->assertContains(Brush::class, $names);
            $this->assertContains(Color::class, $names);
        }

        foreach (['fillRoundedRect', 'strokeRoundedRect', 'drawLine'] as $method) {
            $this->assertTrue(new \ReflectionClass(DrawContext::class)->hasMethod($method));
        }

        // An invalidated DrawContext lets us test cleanup without touching native drawing.
        $ctx = new DrawContext(Ffi::get()->cast('uiDrawContext *', 1));
        $ctx->invalidate();

        $capturedFillPath = null;
        try {
            $ctx->fillPath(Color::rgb(0xFF_0000), static function (Path $p) use (&$capturedFillPath): void {
                $capturedFillPath = $p;
                throw new \RuntimeException('abort fill');
            });
            $this->fail('Expected fillPath callback exception');
        } catch (\RuntimeException) {
            $this->assertInstanceOf(Path::class, $capturedFillPath);
        }
        try {
            $capturedFillPath->handle();
            $this->fail('fillPath did not free Path in finally');
        } catch (\LogicException) {
            $this->addToAssertionCount(1);
        }

        $capturedStrokePath = null;
        try {
            $ctx->strokePath(Color::rgb(0x00_FF00), StrokeParams::solid(2.0), static function (Path $p) use (&$capturedStrokePath): void {
                $capturedStrokePath = $p;
                throw new \RuntimeException('abort stroke');
            });
            $this->fail('Expected strokePath callback exception');
        } catch (\RuntimeException) {
            $this->assertInstanceOf(Path::class, $capturedStrokePath);
        }
        try {
            $capturedStrokePath->handle();
            $this->fail('strokePath did not free Path in finally');
        } catch (\LogicException) {
            $this->addToAssertionCount(1);
        }

        // New shape helpers accept Color directly and reject expired contexts cleanly
        // (proving their temporary Path was freed in finally before the exception escaped).
        foreach ([
            static fn () => $ctx->fillRoundedRect(0.0, 0.0, 50.0, 30.0, 6.0, Color::white()),
            static fn () => $ctx->strokeRoundedRect(0.0, 0.0, 50.0, 30.0, 6.0, Color::black()),
            static fn () => $ctx->drawLine(0.0, 0.0, 50.0, 30.0, Color::rgb(0x11_2233)),
        ] as $call) {
            try {
                $call();
                $this->fail('Expected LogicException from expired DrawContext');
            } catch (\LogicException $e) {
                $this->assertStringContainsString('draw callback', $e->getMessage());
            }
        }

        // drawString() must free TextLayout BEFORE AttributedString in finally;
        // freeing in the wrong order would replace the context exception with
        // "Free every text layout using this attributed string first."
        try {
            $ctx->drawString('hello', new FontDescriptor(), Color::black(), 0.0, 0.0);
            $this->fail('Expected LogicException from expired DrawContext');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('draw callback', $e->getMessage());
        }
    }

    public function testPathRectDelegatesToAddRectangle(): void
    {
        $path = new Path();
        $result = $path->rect(10.0, 20.0, 100.0, 50.0)->end();

        $this->assertSame($path, $result);
        $this->assertFalse(\FFI::isNull($path->drawingHandle()));
    }

    public function testDrawContextDrawTextAliasAndPaintParameterName(): void
    {
        $drawText = new \ReflectionMethod(DrawContext::class, 'drawText');
        $this->assertTrue($drawText->isPublic());
        $this->assertCount(3, $drawText->getParameters());
        $this->assertSame('void', (string) $drawText->getReturnType());

        foreach (['fill', 'stroke', 'fillPath', 'strokePath'] as $method) {
            $params = new \ReflectionMethod(DrawContext::class, $method)->getParameters();
            $paintParam = \in_array($method, ['fill', 'stroke'], true) ? $params[1] : $params[0];
            $this->assertSame('paint', $paintParam->getName(), "Expected \$paint parameter on DrawContext::{$method}()");
        }

        $ctx = new DrawContext(Ffi::get()->cast('uiDrawContext *', 1));
        $ctx->invalidate();
        $layout = new TextLayout(new AttributedString('hello'), new FontDescriptor(), 100.0);

        try {
            $ctx->drawText($layout, 10.0, 20.0);
            $this->fail('Expected LogicException from expired DrawContext');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('draw callback', $e->getMessage());
        } finally {
            $layout->free();
        }
    }
}
