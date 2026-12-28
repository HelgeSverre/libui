<?php

declare(strict_types=1);

/**
 * 2D Vector & Transform Studio — an interactive geometric canvas & affine
 * transform inspector built on libui-ng's v0.9.0 2D drawing primitives.
 *
 * Showcases:
 *   • DrawContext  — fillRoundedRect(), strokeRoundedRect(), drawLine(),
 *                    drawText(), and passing Color & Brush directly to fill(),
 *                    stroke(), fillPath(), and strokePath()
 *   • Path         — rect(), roundedRect(), ellipse(), circle(), arc(),
 *                    quadTo(), and bezierThrough()
 *   • Brush        — linearGradient() & radialGradient() with typed Stop::at(),
 *                    cached as immutable Brush instances and reused across frames
 *   • StrokeParams — immutable solid & dashed strokes with custom dash patterns,
 *                    line caps, and line joins
 *   • Matrix       — live translate(), rotateAround(), scaleAround(), skew(),
 *                    invertible(), transformPoint(), transformSize(), and safe
 *                    clone-before-invert hit-testing
 *   • Events       — AreaKeyEvent::extKey(), AreaMouseEvent::hasModifier(),
 *                    AreaScrollEvent::hasModifier()
 *   • Controls     — fluent Area::queueRedrawAll() & AreaDelegate::redraw()
 *                    paired with live Slider, Checkbox, Combobox, and Button controls
 *
 * Usage:
 *   php examples/vector-studio.php
 *
 * Controls (click the canvas once to focus keyboard input):
 *   • Hover            — live inverse-matrix hit-testing & transformed size readout
 *   • Click shape      — select shape (updates HUD & optional selected-shape pivot)
 *   • Shift + Click    — select shape & cycle color theme preset (rebuilds Brush cache)
 *   • Drag canvas      — pan offset (Alt + Drag pans even when starting on a shape)
 *   • Shift + Drag     — rotate around the active pivot
 *   • Scroll wheel     — zoom in / out
 *   • Shift + Scroll   — rotate smoothly
 *   • Alt + Scroll     — adjust horizontal skew
 *   • Arrow keys       — nudge offset (Shift + Arrow for larger steps)
 *   • PageUp / PageDn  — zoom in / out
 *   • Home             — center pan offset
 *   • [ / ]            — rotate -5° / +5°
 *   • Space / Tab      — cycle selected shape
 *   • 1–4 / T          — switch or cycle color theme preset
 *   • G / H / P        — toggle grid, Bézier handles, or pivot-on-selected
 *   • R / Escape       — reset transform to identity
 */

require __DIR__ . '/../vendor/autoload.php';

use Libui\Area;
use Libui\AreaDelegate;
use Libui\Box;
use Libui\Button;
use Libui\Checkbox;
use Libui\Color;
use Libui\Combobox;
use Libui\Draw\Brush;
use Libui\Draw\DrawContext;
use Libui\Draw\Matrix;
use Libui\Draw\Params\AreaDrawParams;
use Libui\Draw\Params\AreaKeyEvent;
use Libui\Draw\Params\AreaMouseEvent;
use Libui\Draw\Params\AreaScrollEvent;
use Libui\Draw\Path;
use Libui\Draw\Stop;
use Libui\Draw\StrokeParams;
use Libui\Ffi;
use Libui\Generated\Enum\DrawLineCap;
use Libui\Generated\Enum\DrawLineJoin;
use Libui\Generated\Enum\DrawTextAlign;
use Libui\Generated\Enum\ExtKey;
use Libui\Generated\Enum\TextWeight;
use Libui\Generated\Flags\Modifiers;
use Libui\Group;
use Libui\Label;
use Libui\Separator;
use Libui\Slider;
use Libui\Text\Attribute;
use Libui\Text\AttributedString;
use Libui\Text\FontDescriptor;
use Libui\Text\TextLayout;
use Libui\Window;

Ffi::init();

/** Resolve a crisp cross-platform sans-serif font family. */
function studioSansFamily(): string
{
    try {
        return FontDescriptor::systemDefault()->family();
    } catch (\Throwable) {
        return match (PHP_OS_FAMILY) {
            'Darwin' => 'Helvetica Neue',
            'Windows' => 'Segoe UI',
            default => 'Sans',
        };
    }
}

/** Resolve a crisp cross-platform monospace font family for HUD telemetry. */
function studioMonoFamily(): string
{
    return match (PHP_OS_FAMILY) {
        'Darwin' => 'Menlo',
        'Windows' => 'Consolas',
        default => 'Monospace',
    };
}

$sansFamily = studioSansFamily();
$monoFamily = studioMonoFamily();

$studio = new class($sansFamily, $monoFamily) extends AreaDelegate {
    private const float ARTBOARD_W = 520.0;
    private const float ARTBOARD_H = 370.0;

    // Live affine transform state
    public float $offsetX = 0.0;
    public float $offsetY = 0.0;
    public float $rotationDeg = -8.0;
    public float $scale = 1.05;
    public float $skewX = 0.06;

    // Visual style state
    public int $themeIndex = 0;
    public int $strokeStyleIndex = 0;
    public int $capJoinIndex = 0;
    public float $strokeWidth = 2.5;

    // Overlay toggles
    public bool $showGrid = true;
    public bool $showHandles = true;
    public bool $showHud = true;
    public bool $pivotOnSelected = false;

    // Interactive selection & pointer state
    public string $selectedId = 'prism-card';
    public ?string $hoveredId = null;
    public bool $hasMouse = false;
    public float $mouseX = 0.0;
    public float $mouseY = 0.0;
    public float $localX = 0.0;
    public float $localY = 0.0;

    // Drag gesture state
    private string $dragMode = 'none'; // none | pan | rotate
    private float $dragStartX = 0.0;
    private float $dragStartY = 0.0;
    private float $dragOriginOffsetX = 0.0;
    private float $dragOriginOffsetY = 0.0;
    private float $dragOriginRot = 0.0;

    // Viewport cache for keyboard/mouse hit-testing
    private float $lastWidth = 880.0;
    private float $lastHeight = 700.0;

    // Immutable Brush cache — built once per theme and reused across every draw()
    /** @var array<string, Brush> */
    private array $brushCache = [];
    private int $brushCacheTheme = -1;
    private int $brushBuilds = 0;
    private int $frameCount = 0;

    // Viewport backdrop radial Brush cache (rebuilt only on resize or theme switch)
    private ?Brush $viewportGlow = null;
    private string $viewportGlowKey = '';

    // Cached FontDescriptors for clean rendering without per-frame C-buffer churn
    private FontDescriptor $fontHudTitle;
    private FontDescriptor $fontHudMono;
    private FontDescriptor $fontCardTitle;
    private FontDescriptor $fontCardSub;
    private FontDescriptor $fontFooter;

    /** @var (callable(): void)|null */
    public $onStateChanged = null;

    /**
     * Interactive artboard shapes in local artboard coordinates (origin at center).
     *
     * @var array<string, array{
     *     label: string,
     *     kind: string,
     *     x: float,
     *     y: float,
     *     w: float,
     *     h: float,
     *     cx: float,
     *     cy: float,
     *     rx: float,
     *     ry: float
     * }>
     */
    private array $shapes = [
        'prism-card' => [
            'label' => 'Prism Card',
            'kind' => 'rect',
            'x' => -234.0,
            'y' => -156.0,
            'w' => 214.0,
            'h' => 134.0,
            'cx' => -127.0,
            'cy' => -89.0,
            'rx' => 107.0,
            'ry' => 67.0,
        ],
        'radial-orb' => [
            'label' => 'Radial Lens',
            'kind' => 'ellipse',
            'x' => 20.0,
            'y' => -156.0,
            'w' => 214.0,
            'h' => 134.0,
            'cx' => 127.0,
            'cy' => -86.0,
            'rx' => 78.0,
            'ry' => 36.0,
        ],
        'cubic-ribbon' => [
            'label' => 'Cubic Bézier',
            'kind' => 'rect',
            'x' => -234.0,
            'y' => 22.0,
            'w' => 214.0,
            'h' => 134.0,
            'cx' => -127.0,
            'cy' => 89.0,
            'rx' => 107.0,
            'ry' => 67.0,
        ],
        'quad-wave' => [
            'label' => 'Quad Crest',
            'kind' => 'rect',
            'x' => 20.0,
            'y' => 22.0,
            'w' => 214.0,
            'h' => 134.0,
            'cx' => 127.0,
            'cy' => 89.0,
            'rx' => 107.0,
            'ry' => 67.0,
        ],
        'arc-dial' => [
            'label' => 'Arc Compass',
            'kind' => 'circle',
            'x' => -34.0,
            'y' => -34.0,
            'w' => 68.0,
            'h' => 68.0,
            'cx' => 0.0,
            'cy' => 0.0,
            'rx' => 34.0,
            'ry' => 34.0,
        ],
    ];

    /** @var list<string> Hit-test order (front-most first). */
    private array $hitOrder = ['arc-dial', 'radial-orb', 'prism-card', 'cubic-ribbon', 'quad-wave'];

    public function __construct(string $sansFamily, string $monoFamily)
    {
        $this->fontHudTitle = new FontDescriptor($sansFamily, 12.5, TextWeight::Bold);
        $this->fontHudMono = new FontDescriptor($monoFamily, 10.5);
        $this->fontCardTitle = new FontDescriptor($sansFamily, 11.0, TextWeight::Bold);
        $this->fontCardSub = new FontDescriptor($monoFamily, 9.2);
        $this->fontFooter = new FontDescriptor($sansFamily, 10.0);
    }

    /** @return list<string> */
    public function themeNames(): array
    {
        return ['Cyber Prism', 'Solar Ember', 'Emerald Blueprint', 'Nordic Mono'];
    }

    /** @return list<string> */
    public function strokeStyleNames(): array
    {
        return ['Dashed [10, 6]', 'Dash-Dot [14, 5, 3, 5]', 'Dotted [3, 6]', 'Solid'];
    }

    /** @return list<string> */
    public function capJoinNames(): array
    {
        return ['Round / Round', 'Square / Bevel', 'Flat / Miter'];
    }

    /**
     * Active dark-studio theme tokens as typed {@see Color} instances.
     *
     * @return array{
     *     name: string,
     *     bg: Color,
     *     panel: Color,
     *     cardSurface: Color,
     *     border: Color,
     *     grid: Color,
     *     ink: Color,
     *     muted: Color,
     *     accent1: Color,
     *     accent2: Color,
     *     accent3: Color,
     *     highlight: Color
     * }
     */
    private function theme(): array
    {
        return match ($this->themeIndex) {
            1 => [
                'name' => 'SOLAR EMBER',
                'bg' => Color::rgb(0x110E14),
                'panel' => Color::rgb(0x1A141E),
                'cardSurface' => Color::rgb(0x211926, 0.92),
                'border' => Color::rgb(0x3D2E42),
                'grid' => Color::rgb(0x251C2B),
                'ink' => Color::rgb(0xF8F2EE),
                'muted' => Color::rgb(0x9C899E),
                'accent1' => Color::rgb(0xFBBF24),
                'accent2' => Color::rgb(0xFB7185),
                'accent3' => Color::rgb(0xF97316),
                'highlight' => Color::rgb(0xFDE68A),
            ],
            2 => [
                'name' => 'EMERALD BLUEPRINT',
                'bg' => Color::rgb(0x091318),
                'panel' => Color::rgb(0x0F1F26),
                'cardSurface' => Color::rgb(0x132830, 0.92),
                'border' => Color::rgb(0x234652),
                'grid' => Color::rgb(0x152F3A),
                'ink' => Color::rgb(0xE8F7F4),
                'muted' => Color::rgb(0x78A1A6),
                'accent1' => Color::rgb(0x34D399),
                'accent2' => Color::rgb(0x2DD4BF),
                'accent3' => Color::rgb(0x38BDF8),
                'highlight' => Color::rgb(0xA7F3D0),
            ],
            3 => [
                'name' => 'NORDIC MONO',
                'bg' => Color::rgb(0x0E1116),
                'panel' => Color::rgb(0x161B22),
                'cardSurface' => Color::rgb(0x1C222B, 0.92),
                'border' => Color::rgb(0x303947),
                'grid' => Color::rgb(0x1E2530),
                'ink' => Color::rgb(0xF1F5F9),
                'muted' => Color::rgb(0x8896AA),
                'accent1' => Color::rgb(0x93C5FD),
                'accent2' => Color::rgb(0xCBD5E1),
                'accent3' => Color::rgb(0x60A5FA),
                'highlight' => Color::rgb(0xFFFFFF),
            ],
            default => [
                'name' => 'CYBER PRISM',
                'bg' => Color::rgb(0x0B0F1A),
                'panel' => Color::rgb(0x12192A),
                'cardSurface' => Color::rgb(0x162033, 0.92),
                'border' => Color::rgb(0x283854),
                'grid' => Color::rgb(0x172136),
                'ink' => Color::rgb(0xECF3FF),
                'muted' => Color::rgb(0x7C90B0),
                'accent1' => Color::rgb(0x38BDF8),
                'accent2' => Color::rgb(0xA78BFA),
                'accent3' => Color::rgb(0xF472B6),
                'highlight' => Color::rgb(0xE0F2FE),
            ],
        };
    }

    /**
     * Build and cache immutable gradient Brush instances once per theme.
     *
     * Because all artboard brushes live in artboard-local coordinates, panning,
     * zooming, rotating, and skewing never rebuild a single Brush — reusing the
     * cached uiDrawBrush CData across frames.
     *
     * @return array<string, Brush>
     */
    private function brushes(): array
    {
        if ($this->brushCacheTheme === $this->themeIndex && $this->brushCache !== []) {
            return $this->brushCache;
        }

        $t = $this->theme();
        $this->brushCache = [
            'artboardBg' => Brush::linearGradient(-260.0, -185.0, 260.0, 185.0, [
                Stop::at(0.0, $t['panel']),
                Stop::at(0.55, $t['cardSurface']),
                Stop::at(1.0, $t['bg']),
            ]),
            'cardFill' => Brush::linearGradient(-234.0, -156.0, -20.0, -22.0, [
                Stop::at(0.0, $t['accent2']->withAlpha(0.24)),
                Stop::at(0.55, $t['cardSurface']),
                Stop::at(1.0, $t['accent1']->withAlpha(0.16)),
            ]),
            'cardAccentStroke' => Brush::linearGradient(-180.0, -124.0, -84.0, -56.0, [
                Stop::at(0.0, $t['accent1']),
                Stop::at(0.5, $t['accent2']),
                Stop::at(1.0, $t['accent3']),
            ]),
            'orbGlow' => Brush::radialGradient(127.0, -86.0, 82.0, [
                Stop::at(0.0, $t['accent2']->withAlpha(0.36)),
                Stop::at(0.55, $t['accent1']->withAlpha(0.14)),
                Stop::at(1.0, $t['accent1']->withAlpha(0.0)),
            ]),
            'orbCore' => Brush::radialGradient(119.0, -94.0, 28.0, [
                Stop::at(0.0, $t['highlight']),
                Stop::at(0.42, $t['accent1']),
                Stop::at(1.0, $t['accent2']->withAlpha(0.85)),
            ]),
            'arcStroke' => Brush::linearGradient(92.0, -121.0, 162.0, -51.0, [
                Stop::at(0.0, $t['accent3']),
                Stop::at(0.5, $t['accent1']),
                Stop::at(1.0, $t['highlight']),
            ]),
            'bezierStroke' => Brush::linearGradient(-210.0, 124.0, -44.0, 60.0, [
                Stop::at(0.0, $t['accent3']),
                Stop::at(0.5, $t['accent2']),
                Stop::at(1.0, $t['accent1']),
            ]),
            'waveFill' => Brush::linearGradient(40.0, 56.0, 214.0, 138.0, [
                Stop::at(0.0, $t['accent1']->withAlpha(0.42)),
                Stop::at(0.6, $t['accent2']->withAlpha(0.22)),
                Stop::at(1.0, $t['accent3']->withAlpha(0.06)),
            ]),
            'compassGlow' => Brush::radialGradient(0.0, 0.0, 42.0, [
                Stop::at(0.0, $t['accent1']->withAlpha(0.45)),
                Stop::at(0.6, $t['accent2']->withAlpha(0.12)),
                Stop::at(1.0, $t['accent1']->withAlpha(0.0)),
            ]),
            'hudBg' => Brush::linearGradient(16.0, 16.0, 392.0, 182.0, [
                Stop::at(0.0, $t['panel']->withAlpha(0.92)),
                Stop::at(1.0, $t['bg']->withAlpha(0.86)),
            ]),
        ];

        $this->brushCacheTheme = $this->themeIndex;
        $this->brushBuilds++;

        return $this->brushCache;
    }

    /** Cached screen-space spotlight radial Brush (rebuilt only on resize or theme switch). */
    private function viewportGlowBrush(float $w, float $h): Brush
    {
        $key = sprintf('%d:%d:%d', (int) round($w), (int) round($h), $this->themeIndex);
        if ($this->viewportGlow !== null && $this->viewportGlowKey === $key) {
            return $this->viewportGlow;
        }

        $t = $this->theme();
        $radius = max($w, $h) * 0.62;
        $this->viewportGlow = Brush::radialGradient($w * 0.5, $h * 0.5, $radius, [
            Stop::at(0.0, $t['accent2']->withAlpha(0.14)),
            Stop::at(0.48, $t['accent1']->withAlpha(0.05)),
            Stop::at(1.0, $t['bg']->withAlpha(0.0)),
        ]);
        $this->viewportGlowKey = $key;

        return $this->viewportGlow;
    }

    /** Build the active immutable StrokeParams matching the sidebar settings. */
    private function activeStroke(?float $thicknessOverride = null, float $phase = 0.0): StrokeParams
    {
        [$cap, $join] = match ($this->capJoinIndex) {
            1 => [DrawLineCap::Square, DrawLineJoin::Bevel],
            2 => [DrawLineCap::Flat, DrawLineJoin::Miter],
            default => [DrawLineCap::Round, DrawLineJoin::Round],
        };

        $dashes = match ($this->strokeStyleIndex) {
            1 => [14.0, 5.0, 3.0, 5.0],
            2 => [3.0, 6.0],
            3 => [],
            default => [10.0, 6.0],
        };

        $stroke = StrokeParams::solid($thicknessOverride ?? $this->strokeWidth)
            ->withCap($cap)
            ->withJoin($join)
            ->withMiterLimit(6.0);

        return $dashes === [] ? $stroke : $stroke->withDashed($dashes, $phase);
    }

    /**
     * Local-space pivot coordinates for rotateAround() and scaleAround().
     *
     * @return array{float, float}
     */
    private function activePivot(): array
    {
        if ($this->pivotOnSelected) {
            $selected = $this->shapes[$this->selectedId] ?? null;
            if ($selected !== null) {
                return [$selected['cx'], $selected['cy']];
            }
        }

        return [0.0, 0.0];
    }

    /**
     * Compose the live affine Matrix from local artboard space to viewport space.
     *
     * libui's uiDrawMatrix operations apply in left-to-right row-vector order:
     * skew -> scaleAround(pivot) -> rotateAround(pivot) -> translate(center + offset).
     */
    public function buildMatrix(float $w, float $h): Matrix
    {
        [$px, $py] = $this->activePivot();

        return new Matrix()
            ->skew($this->skewX, 0.0)
            ->scaleAround($px, $py, $this->scale, $this->scale)
            ->rotateAround($px, $py, deg2rad($this->rotationDeg))
            ->translate(($w * 0.5) + $this->offsetX, ($h * 0.5) + $this->offsetY);
    }

    /** Hit-test a local-space coordinate against the 5 interactive shapes. */
    private function hitTestLocal(float $lx, float $ly): ?string
    {
        foreach ($this->hitOrder as $id) {
            $s = $this->shapes[$id];
            $hit = match ($s['kind']) {
                'circle' => hypot($lx - $s['cx'], $ly - $s['cy']) <= $s['rx'],
                'ellipse' => ((($lx - $s['cx']) / $s['rx']) ** 2 + (($ly - $s['cy']) / $s['ry']) ** 2) <= 1.0,
                default => $lx >= $s['x'] && $lx <= ($s['x'] + $s['w']) && $ly >= $s['y'] && $ly <= ($s['y'] + $s['h']),
            };

            if ($hit) {
                return $id;
            }
        }

        return null;
    }

    /** Map a screen point through a safe clone-and-invert Matrix to update hover state. */
    private function updateHoverFromScreen(float $sx, float $sy, float $w, float $h): void
    {
        $matrix = $this->buildMatrix($w, $h);
        if (! $matrix->invertible()) {
            $this->hoveredId = null;
            return;
        }

        // Safe clone prevents mutating the forward Matrix during inversion.
        [$lx, $ly] = (clone $matrix)->invert()->transformPoint($sx, $sy);
        $this->localX = $lx;
        $this->localY = $ly;
        $this->hoveredId = $this->hitTestLocal($lx, $ly);
    }

    public function resetTransform(): void
    {
        $this->offsetX = 0.0;
        $this->offsetY = 0.0;
        $this->rotationDeg = 0.0;
        $this->scale = 1.0;
        $this->skewX = 0.0;
        $this->notifyStateChanged();
    }

    public function applyDemoPose(): void
    {
        $this->offsetX = 18.0;
        $this->offsetY = 12.0;
        $this->rotationDeg = -14.0;
        $this->scale = 1.14;
        $this->skewX = 0.16;
        $this->notifyStateChanged();
    }

    public function cycleSelection(): void
    {
        $ids = array_keys($this->shapes);
        $idx = array_search($this->selectedId, $ids, true);
        $next = $idx === false ? 0 : ($idx + 1) % count($ids);
        $this->selectedId = $ids[$next];
        $this->notifyStateChanged();
    }

    public function cycleTheme(): void
    {
        $this->themeIndex = ($this->themeIndex + 1) % count($this->themeNames());
        $this->notifyStateChanged();
    }

    private function notifyStateChanged(): void
    {
        if ($this->onStateChanged !== null) {
            ($this->onStateChanged)();
        }
    }

    public function draw(DrawContext $ctx, AreaDrawParams $p): void
    {
        $this->frameCount++;
        $w = max($p->areaWidth, $p->clipX + $p->clipWidth);
        $h = max($p->areaHeight, $p->clipY + $p->clipHeight);
        $this->lastWidth = $w;
        $this->lastHeight = $h;

        $t = $this->theme();
        $brushes = $this->brushes();
        $matrix = $this->buildMatrix($w, $h);

        // Keep local cursor projection in sync even when transforms change via sliders/keys.
        if ($this->hasMouse && $matrix->invertible()) {
            [$this->localX, $this->localY] = (clone $matrix)->invert()->transformPoint($this->mouseX, $this->mouseY);
            $this->hoveredId = $this->hitTestLocal($this->localX, $this->localY);
        }

        // 1. Dark studio backdrop + cached radial spotlight glow
        $ctx->fillRect(0.0, 0.0, $w, $h, $t['bg']);
        $ctx->fillRect(0.0, 0.0, $w, $h, $this->viewportGlowBrush($w, $h));

        if ($this->showGrid) {
            $this->drawViewportGrid($ctx, $w, $h, $t);
        }

        // 2. Transformed vector composition in artboard-local space
        $ctx->save();
        $ctx->transform($matrix);

        $this->drawArtboardPlate($ctx, $t, $brushes);
        $this->drawPrismCard($ctx, $t, $brushes);
        $this->drawRadialOrb($ctx, $t, $brushes);
        $this->drawCubicRibbon($ctx, $t, $brushes);
        $this->drawQuadWave($ctx, $t, $brushes);
        $this->drawArcDial($ctx, $t, $brushes);
        $this->drawSelectionAndHover($ctx, $t);
        $this->drawLocalCursorReticle($ctx, $t);

        $ctx->restore();

        // 3. Screen-space pivot marker (computed via Matrix::transformPoint())
        $this->drawScreenPivotMarker($ctx, $matrix, $t);

        // 4. Floating live Transform & Inverse-Matrix Hit-Test HUD
        if ($this->showHud) {
            $this->drawHud($ctx, $matrix, $t, $brushes);
        }

        $this->drawFooterHint($ctx, $w, $h, $t);
    }

    /** @param array<string, mixed> $t */
    private function drawViewportGrid(DrawContext $ctx, float $w, float $h, array $t): void
    {
        $step = 32.0;
        $minor = StrokeParams::solid(1.0);
        $major = StrokeParams::solid(1.25);
        $minorColor = $t['grid'];
        $majorColor = $t['border']->withAlpha(0.55);

        for ($x = $step; $x < $w; $x += $step) {
            $isMajor = ((int) round($x / $step) % 4) === 0;
            $ctx->drawLine($x, 0.0, $x, $h, $isMajor ? $majorColor : $minorColor, $isMajor ? $major : $minor);
        }
        for ($y = $step; $y < $h; $y += $step) {
            $isMajor = ((int) round($y / $step) % 4) === 0;
            $ctx->drawLine(0.0, $y, $w, $y, $isMajor ? $majorColor : $minorColor, $isMajor ? $major : $minor);
        }
    }

    /**
     * @param array<string, mixed> $t
     * @param array<string, Brush> $brushes
     */
    private function drawArtboardPlate(DrawContext $ctx, array $t, array $brushes): void
    {
        $halfW = self::ARTBOARD_W * 0.5;
        $halfH = self::ARTBOARD_H * 0.5;

        // Outer dashed bleed boundary using strokeRoundedRect() + custom StrokeParams
        $bleedStroke = StrokeParams::solid(1.0)->withCap(DrawLineCap::Round)->withDashed([6.0, 6.0]);
        $ctx->strokeRoundedRect(-$halfW - 10.0, -$halfH - 10.0, self::ARTBOARD_W + 20.0, self::ARTBOARD_H + 20.0, 22.0, $t['border']->withAlpha(0.7), $bleedStroke);

        // Main artboard surface using cached linearGradient Brush
        $ctx->fillRoundedRect(-$halfW, -$halfH, self::ARTBOARD_W, self::ARTBOARD_H, 16.0, $brushes['artboardBg']);
        $ctx->strokeRoundedRect(-$halfW, -$halfH, self::ARTBOARD_W, self::ARTBOARD_H, 16.0, $t['border'], StrokeParams::solid(1.25));

        // Local coordinate axes across the artboard
        if ($this->showGrid) {
            $axisStroke = StrokeParams::solid(1.0)->withDashed([4.0, 4.0]);
            $axisColor = $t['muted']->withAlpha(0.32);
            $ctx->drawLine(-$halfW + 14.0, 0.0, $halfW - 14.0, 0.0, $axisColor, $axisStroke);
            $ctx->drawLine(0.0, -$halfH + 14.0, 0.0, $halfH - 14.0, $axisColor, $axisStroke);
        }

        // Corner registration crop marks via drawLine()
        $tick = 10.0;
        $pad = 16.0;
        $markColor = $t['accent1']->withAlpha(0.5);
        $markStroke = StrokeParams::solid(1.2)->withCap(DrawLineCap::Square);
        foreach ([[-1, -1], [1, -1], [-1, 1], [1, 1]] as [$sx, $sy]) {
            $cx = $sx * ($halfW + $pad);
            $cy = $sy * ($halfH + $pad);
            $ctx->drawLine($cx, $cy, $cx - ($sx * $tick), $cy, $markColor, $markStroke);
            $ctx->drawLine($cx, $cy, $cx, $cy - ($sy * $tick), $markColor, $markStroke);
        }
    }

    /**
     * Shape 01: Prism Card — fillRoundedRect(Brush), Path::rect(), explicit
     * DrawContext::fill($path, Color) and DrawContext::stroke($path, Brush).
     *
     * @param array<string, mixed> $t
     * @param array<string, Brush> $brushes
     */
    private function drawPrismCard(DrawContext $ctx, array $t, array $brushes): void
    {
        $s = $this->shapes['prism-card'];
        $ctx->fillRoundedRect($s['x'], $s['y'], $s['w'], $s['h'], 12.0, $brushes['cardFill']);
        $ctx->strokeRoundedRect($s['x'], $s['y'], $s['w'], $s['h'], 12.0, $t['border'], StrokeParams::solid(1.1));

        // Back rectangle tile: explicit Path::rect() + DrawContext::fill($path, Color)
        $backTile = new Path();
        try {
            $backTile->rect(-212.0, -108.0, 72.0, 58.0)->end();
            $ctx->fill($backTile, $t['accent2']->withAlpha(0.28));
        } finally {
            $backTile->free();
        }

        // Front overlapping tile: explicit Path::rect() + DrawContext::fill(Brush) & stroke(Brush)
        $frontTile = new Path();
        try {
            $frontTile->rect(-180.0, -120.0, 98.0, 64.0)->end();
            $ctx->fill($frontTile, $brushes['cardFill']);
            $ctx->stroke($frontTile, $brushes['cardAccentStroke'], $this->activeStroke());
        } finally {
            $frontTile->free();
        }

        // Color token swatch pills via fillRoundedRect(Color)
        $swatches = [$t['accent1'], $t['accent2'], $t['accent3'], $t['highlight']];
        foreach ($swatches as $i => $swatch) {
            $ctx->fillRoundedRect(-64.0, -118.0 + ($i * 17.0), 26.0, 11.0, 4.0, $swatch);
        }

        $ctx->drawString('01  PRISM CARD', $this->fontCardTitle, $t['ink'], $s['x'] + 14.0, $s['y'] + 11.0);
        $ctx->drawString('Path::rect · fill/stroke', $this->fontCardSub, $t['muted'], $s['x'] + 14.0, $s['y'] + $s['h'] - 22.0);
    }

    /**
     * Shape 02: Radial Lens — Path::ellipse(), Path::circle(), Path::arc(),
     * cached radialGradient Brush, and explicit DrawContext::fill($path, Brush).
     *
     * @param array<string, mixed> $t
     * @param array<string, Brush> $brushes
     */
    private function drawRadialOrb(DrawContext $ctx, array $t, array $brushes): void
    {
        $s = $this->shapes['radial-orb'];
        $cx = $s['cx'];
        $cy = $s['cy'];

        // Soft card container so labels and orbital rings have crisp breathing room
        $ctx->fillRoundedRect($s['x'], $s['y'], $s['w'], $s['h'], 12.0, $t['cardSurface']);
        $ctx->strokeRoundedRect($s['x'], $s['y'], $s['w'], $s['h'], 12.0, $t['border'], StrokeParams::solid(1.1));

        // Soft elliptical glow via fillPath(Brush, Path::ellipse())
        $ctx->fillPath($brushes['orbGlow'], static fn (Path $p) => $p->ellipse($cx, $cy, $s['rx'], $s['ry']));

        // Dashed orbital ellipse ring via strokePath(Color, StrokeParams, Path::ellipse())
        $ctx->strokePath($t['accent1']->withAlpha(0.75), $this->activeStroke(1.8), static fn (Path $p) => $p->ellipse($cx, $cy, $s['rx'] - 6.0, $s['ry'] - 4.0));

        // Inner circular core: explicit Path::circle() + DrawContext::fill($path, Brush)
        $core = new Path();
        try {
            $core->circle($cx, $cy, 21.0)->end();
            $ctx->fill($core, $brushes['orbCore']);
        } finally {
            $core->free();
        }

        // Swept arc gauge around the core via Path::arc() + strokePath(Brush)
        $arcStroke = StrokeParams::solid($this->strokeWidth + 1.2)->withCap(DrawLineCap::Round);
        $ctx->strokePath($brushes['arcStroke'], $arcStroke, static fn (Path $p) => $p->arc($cx, $cy, 30.0, -\M_PI * 0.78, \M_PI * 1.42));

        $ctx->drawString('02  RADIAL LENS', $this->fontCardTitle, $t['ink'], $s['x'] + 14.0, $s['y'] + 11.0);
        $ctx->drawString('ellipse · circle · arc', $this->fontCardSub, $t['muted'], $s['x'] + 14.0, $s['y'] + $s['h'] - 22.0);
    }

    /**
     * Shape 03: Cubic Bézier — Path::bezierThrough(), tangent handles via
     * drawLine(), and anchor/control nodes via Path::circle().
     *
     * @param array<string, mixed> $t
     * @param array<string, Brush> $brushes
     */
    private function drawCubicRibbon(DrawContext $ctx, array $t, array $brushes): void
    {
        $s = $this->shapes['cubic-ribbon'];
        $ctx->fillRoundedRect($s['x'], $s['y'], $s['w'], $s['h'], 12.0, $t['cardSurface']);
        $ctx->strokeRoundedRect($s['x'], $s['y'], $s['w'], $s['h'], 12.0, $t['border'], StrokeParams::solid(1.1));

        [$x0, $y0] = [-210.0, 118.0];
        [$c1x, $c1y] = [-168.0, 56.0];
        [$c2x, $c2y] = [-86.0, 124.0];
        [$x1, $y1] = [-44.0, 64.0];

        // Soft ambient glow under the cubic Bézier
        $glowStroke = StrokeParams::solid($this->strokeWidth + 6.0)->withCap(DrawLineCap::Round);
        $ctx->strokePath(
            $t['accent2']->withAlpha(0.22),
            $glowStroke,
            static fn (Path $p) => $p->bezierThrough($x0, $y0, $c1x, $c1y, $c2x, $c2y, $x1, $y1),
        );

        // Primary cubic Bézier stroked with cached linear gradient Brush + active StrokeParams
        $ctx->strokePath(
            $brushes['bezierStroke'],
            $this->activeStroke($this->strokeWidth + 0.5),
            static fn (Path $p) => $p->bezierThrough($x0, $y0, $c1x, $c1y, $c2x, $c2y, $x1, $y1),
        );

        if ($this->showHandles) {
            $tangentStroke = StrokeParams::solid(1.0)->withDashed([3.0, 3.0]);
            $ctx->drawLine($x0, $y0, $c1x, $c1y, $t['muted'], $tangentStroke);
            $ctx->drawLine($x1, $y1, $c2x, $c2y, $t['muted'], $tangentStroke);

            // Control handles
            foreach ([[$c1x, $c1y], [$c2x, $c2y]] as [$hx, $hy]) {
                $ctx->fillPath($t['panel'], static fn (Path $p) => $p->circle($hx, $hy, 4.0));
                $ctx->strokePath($t['accent3'], StrokeParams::solid(1.5), static fn (Path $p) => $p->circle($hx, $hy, 4.0));
            }
            // Endpoint anchors
            foreach ([[$x0, $y0], [$x1, $y1]] as [$ax, $ay]) {
                $ctx->fillPath($t['highlight'], static fn (Path $p) => $p->circle($ax, $ay, 4.5));
            }
        }

        $ctx->drawString('03  CUBIC BÉZIER', $this->fontCardTitle, $t['ink'], $s['x'] + 14.0, $s['y'] + 11.0);
        $ctx->drawString('Path::bezierThrough()', $this->fontCardSub, $t['muted'], $s['x'] + 14.0, $s['y'] + $s['h'] - 22.0);
    }

    /**
     * Shape 04: Quad Crest — Path::quadTo(), fillPath(Brush), and explicit
     * DrawContext::stroke($path, Color, StrokeParams).
     *
     * @param array<string, mixed> $t
     * @param array<string, Brush> $brushes
     */
    private function drawQuadWave(DrawContext $ctx, array $t, array $brushes): void
    {
        $s = $this->shapes['quad-wave'];
        $ctx->fillRoundedRect($s['x'], $s['y'], $s['w'], $s['h'], 12.0, $t['cardSurface']);
        $ctx->strokeRoundedRect($s['x'], $s['y'], $s['w'], $s['h'], 12.0, $t['border'], StrokeParams::solid(1.1));

        // Filled wave body under dual quadratic Bézier segments
        $ctx->fillPath($brushes['waveFill'], static function (Path $p): void {
            $p
                ->newFigure(40.0, 118.0)
                ->quadTo(84.0, 56.0, 127.0, 92.0)
                ->quadTo(170.0, 124.0, 214.0, 64.0)
                ->lineTo(214.0, 126.0)
                ->lineTo(40.0, 126.0)
                ->closeFigure();
        });

        // Stroked quadratic crest: explicit Path::quadTo() + DrawContext::stroke($path, Color, $stroke)
        $crest = new Path();
        try {
            $crest
                ->newFigure(40.0, 118.0)
                ->quadTo(84.0, 56.0, 127.0, 92.0)
                ->quadTo(170.0, 124.0, 214.0, 64.0)
                ->end();
            $ctx->stroke($crest, $t['accent1'], $this->activeStroke($this->strokeWidth + 0.5));
        } finally {
            $crest->free();
        }

        if ($this->showHandles) {
            $hullStroke = StrokeParams::solid(1.0)->withDashed([3.0, 3.0]);
            $ctx->drawLine(40.0, 118.0, 84.0, 56.0, $t['muted'], $hullStroke);
            $ctx->drawLine(84.0, 56.0, 127.0, 92.0, $t['muted'], $hullStroke);
            $ctx->drawLine(127.0, 92.0, 170.0, 124.0, $t['muted'], $hullStroke);
            $ctx->drawLine(170.0, 124.0, 214.0, 64.0, $t['muted'], $hullStroke);

            foreach ([[84.0, 56.0], [170.0, 124.0]] as [$qx, $qy]) {
                $ctx->fillPath($t['panel'], static fn (Path $p) => $p->circle($qx, $qy, 4.0));
                $ctx->strokePath($t['accent1'], StrokeParams::solid(1.5), static fn (Path $p) => $p->circle($qx, $qy, 4.0));
            }
        }

        $ctx->drawString('04  QUAD CREST', $this->fontCardTitle, $t['ink'], $s['x'] + 14.0, $s['y'] + 11.0);
        $ctx->drawString('Path::quadTo() · stroke', $this->fontCardSub, $t['muted'], $s['x'] + 14.0, $s['y'] + $s['h'] - 22.0);
    }

    /**
     * Shape 05: Arc Compass — central origin medallion using fillPath(Brush),
     * fillPath(Color), Path::arc(), and drawLine().
     *
     * @param array<string, mixed> $t
     * @param array<string, Brush> $brushes
     */
    private function drawArcDial(DrawContext $ctx, array $t, array $brushes): void
    {
        $ctx->fillPath($brushes['compassGlow'], static fn (Path $p) => $p->circle(0.0, 0.0, 42.0));
        $ctx->fillPath($t['panel'], static fn (Path $p) => $p->circle(0.0, 0.0, 32.0));
        $ctx->strokePath($t['border'], StrokeParams::solid(1.2), static fn (Path $p) => $p->circle(0.0, 0.0, 32.0));

        $arcMain = StrokeParams::solid(3.0)->withCap(DrawLineCap::Round);
        $arcSub = StrokeParams::solid(2.2)->withCap(DrawLineCap::Round);
        $ctx->strokePath($t['accent1'], $arcMain, static fn (Path $p) => $p->arc(0.0, 0.0, 23.0, -\M_PI * 0.65, \M_PI * 1.15));
        $ctx->strokePath($t['accent3'], $arcSub, static fn (Path $p) => $p->arc(0.0, 0.0, 23.0, \M_PI * 0.68, \M_PI * 0.48));

        $ctx->drawLine(-9.0, 0.0, 9.0, 0.0, $t['muted'], StrokeParams::solid(1.1));
        $ctx->drawLine(0.0, -9.0, 0.0, 9.0, $t['muted'], StrokeParams::solid(1.1));
        $ctx->fillPath($t['highlight'], static fn (Path $p) => $p->circle(0.0, 0.0, 3.2));
    }

    /**
     * Highlight the currently hovered and selected shapes using Path::roundedRect(),
     * Path::ellipse(), and Path::circle() in local artboard space.
     *
     * @param array<string, mixed> $t
     */
    private function drawSelectionAndHover(DrawContext $ctx, array $t): void
    {
        if ($this->hoveredId !== null && $this->hoveredId !== $this->selectedId) {
            $this->strokeShapeOutline(
                $ctx,
                $this->shapes[$this->hoveredId],
                $t['highlight']->withAlpha(0.72),
                StrokeParams::solid(1.8)->withCap(DrawLineCap::Round)->withDashed([5.0, 4.0]),
                5.0,
            );
        }

        $selected = $this->shapes[$this->selectedId] ?? null;
        if ($selected !== null) {
            $this->strokeShapeOutline(
                $ctx,
                $selected,
                $t['accent1'],
                StrokeParams::solid(2.2)->withCap(DrawLineCap::Round),
                6.0,
            );
        }
    }

    /**
     * @param array{kind: string, x: float, y: float, w: float, h: float, cx: float, cy: float, rx: float, ry: float} $s
     */
    private function strokeShapeOutline(DrawContext $ctx, array $s, Color $color, StrokeParams $stroke, float $pad): void
    {
        $ctx->strokePath($color, $stroke, static function (Path $p) use ($s, $pad): void {
            match ($s['kind']) {
                'circle' => $p->circle($s['cx'], $s['cy'], $s['rx'] + $pad),
                'ellipse' => $p->ellipse($s['cx'], $s['cy'], $s['rx'] + $pad, $s['ry'] + $pad),
                default => $p->roundedRect($s['x'] - $pad, $s['y'] - $pad, $s['w'] + ($pad * 2.0), $s['h'] + ($pad * 2.0), 15.0),
            };
        });
    }

    /**
     * Draw a subtle local-space reticle at the inverse-transformed cursor point
     * whenever the pointer sits over the artboard.
     *
     * @param array<string, mixed> $t
     */
    private function drawLocalCursorReticle(DrawContext $ctx, array $t): void
    {
        if (! $this->hasMouse) {
            return;
        }
        $halfW = self::ARTBOARD_W * 0.5;
        $halfH = self::ARTBOARD_H * 0.5;
        if (abs($this->localX) > ($halfW + 24.0) || abs($this->localY) > ($halfH + 24.0)) {
            return;
        }

        $lx = $this->localX;
        $ly = $this->localY;
        $color = $this->hoveredId !== null ? $t['accent3'] : $t['muted']->withAlpha(0.75);
        $ctx->drawLine($lx - 7.0, $ly, $lx + 7.0, $ly, $color, StrokeParams::solid(1.1));
        $ctx->drawLine($lx, $ly - 7.0, $lx, $ly + 7.0, $color, StrokeParams::solid(1.1));
        $ctx->fillPath($color, static fn (Path $p) => $p->circle($lx, $ly, 2.2));
    }

    /**
     * Project the local pivot through Matrix::transformPoint() to mark the exact
     * screen-space anchor around which rotation and scaling occur.
     *
     * @param array<string, mixed> $t
     */
    private function drawScreenPivotMarker(DrawContext $ctx, Matrix $matrix, array $t): void
    {
        [$px, $py] = $this->activePivot();
        [$sx, $sy] = $matrix->transformPoint($px, $py);

        $ringStroke = StrokeParams::solid(1.4)->withCap(DrawLineCap::Round)->withDashed([3.0, 3.0]);
        $ctx->strokePath($t['accent3']->withAlpha(0.85), $ringStroke, static fn (Path $p) => $p->circle($sx, $sy, 9.0));
        $ctx->fillPath($t['accent3'], static fn (Path $p) => $p->circle($sx, $sy, 2.4));
    }

    /**
     * Floating glass HUD showing live Matrix state, inverse-transformed cursor
     * coordinates, Matrix::transformSize() bounds, and cached Brush stats.
     *
     * @param array<string, mixed> $t
     * @param array<string, Brush> $brushes
     */
    private function drawHud(DrawContext $ctx, Matrix $matrix, array $t, array $brushes): void
    {
        $x = 16.0;
        $y = 16.0;
        $w = 416.0;
        $h = 164.0;

        $ctx->fillRoundedRect($x, $y, $w, $h, 12.0, $brushes['hudBg']);
        $ctx->strokeRoundedRect($x, $y, $w, $h, 12.0, $t['border'], StrokeParams::solid(1.1));

        // Rich multi-span title rendered with DrawContext::drawText()
        $this->drawRichHudHeader($ctx, $x + 14.0, $y + 11.0, $w - 28.0, $t);

        $ctx->drawLine($x + 14.0, $y + 34.0, $x + $w - 14.0, $y + 34.0, $t['border']->withAlpha(0.85), StrokeParams::solid(1.0));

        // Target shape (hovered takes priority, else selected)
        $targetId = $this->hoveredId ?? $this->selectedId;
        $target = $this->shapes[$targetId];
        [$tw, $th] = $matrix->transformSize($target['w'], $target['h']);
        [$tcx, $tcy] = $matrix->transformPoint($target['cx'], $target['cy']);

        $invLabel = $matrix->invertible() ? 'YES' : 'NO';
        $matrixLine = sprintf('rot %+5.1f°  scale %.2f×  skew %+.2f  inv:%s', $this->rotationDeg, $this->scale, $this->skewX, $invLabel);

        $cursorLine = $this->hasMouse
            ? sprintf('scr (%5.1f, %5.1f) → loc (%+6.1f, %+6.1f)', $this->mouseX, $this->mouseY, $this->localX, $this->localY)
            : 'hover canvas for inverse-matrix hit-test';

        $prefix = $this->hoveredId !== null ? 'Hover' : 'Sel';
        $targetLine = sprintf('%s: %-12s  Δ %.0f×%.0f px', $prefix, $target['label'], abs($tw), abs($th));
        $centerLine = sprintf('ctr→scr (%5.1f, %5.1f)  off (%+.0f, %+.0f)', $tcx, $tcy, $this->offsetX, $this->offsetY);
        $cacheLine = sprintf('Brushes: %d cached (%d build%s · %d frames)', count($brushes), $this->brushBuilds, $this->brushBuilds === 1 ? '' : 's', $this->frameCount);

        $rowY = $y + 44.0;
        $ctx->drawString($matrixLine, $this->fontHudMono, $t['ink'], $x + 14.0, $rowY);
        $ctx->drawString($cursorLine, $this->fontHudMono, $this->hoveredId !== null ? $t['accent3'] : $t['accent1'], $x + 14.0, $rowY + 22.0);
        $ctx->drawString($targetLine, $this->fontHudMono, $t['highlight'], $x + 14.0, $rowY + 44.0);
        $ctx->drawString($centerLine, $this->fontHudMono, $t['muted'], $x + 14.0, $rowY + 66.0);
        $ctx->drawString($cacheLine, $this->fontHudMono, $t['accent2'], $x + 14.0, $rowY + 88.0);
    }

    /**
     * Render a multi-colored rich text header via AttributedString + TextLayout
     * + DrawContext::drawText(), freeing native text resources deterministically.
     *
     * @param array<string, mixed> $t
     */
    private function drawRichHudHeader(DrawContext $ctx, float $x, float $y, float $width, array $t): void
    {
        $string = new AttributedString();
        $layout = null;
        try {
            $string->append('VECTOR STUDIO', Attribute::color($t['ink']), Attribute::weight(TextWeight::Bold));
            $string->append('   ·   ', Attribute::color($t['muted']));
            $string->append($t['name'], Attribute::color($t['accent1']), Attribute::weight(TextWeight::Bold));

            $layout = new TextLayout($string, $this->fontHudTitle, $width, DrawTextAlign::Left);
            $ctx->drawText($layout, $x, $y);
        } finally {
            $layout?->free();
            $string->free();
        }
    }

    /** @param array<string, mixed> $t */
    private function drawFooterHint(DrawContext $ctx, float $w, float $h, array $t): void
    {
        $barH = 28.0;
        $y = $h - $barH - 12.0;
        $barW = min($w - 28.0, 780.0);
        if ($barW < 220.0) {
            return;
        }
        $x = ($w - $barW) * 0.5;

        $ctx->fillRoundedRect($x, $y, $barW, $barH, 8.0, $t['panel']->withAlpha(0.84));
        $ctx->strokeRoundedRect($x, $y, $barW, $barH, 8.0, $t['border']->withAlpha(0.7), StrokeParams::solid(1.0));
        $ctx->drawString(
            'Scroll: Zoom · Shift+Scroll: Rotate · Alt+Scroll: Skew · Drag: Pan · Arrows: Nudge · Shift+Click: Theme · R/Esc: Reset',
            $this->fontFooter,
            $t['muted'],
            $x + 10.0,
            $y + 7.0,
            max(100.0, $barW - 20.0),
            DrawTextAlign::Center,
        );
    }

    public function mouse(AreaMouseEvent $e): void
    {
        $this->lastWidth = $e->areaWidth > 0 ? $e->areaWidth : $this->lastWidth;
        $this->lastHeight = $e->areaHeight > 0 ? $e->areaHeight : $this->lastHeight;
        $this->mouseX = $e->x;
        $this->mouseY = $e->y;
        $this->hasMouse = true;

        if ($e->down === 1) {
            $this->updateHoverFromScreen($e->x, $e->y, $this->lastWidth, $this->lastHeight);
            $this->dragStartX = $e->x;
            $this->dragStartY = $e->y;
            $this->dragOriginOffsetX = $this->offsetX;
            $this->dragOriginOffsetY = $this->offsetY;
            $this->dragOriginRot = $this->rotationDeg;

            $shift = $e->hasModifier(Modifiers::Shift);
            $alt = $e->hasModifier(Modifiers::Alt);

            if ($this->hoveredId !== null && ! $alt) {
                $this->selectedId = $this->hoveredId;
                if ($shift) {
                    $this->cycleTheme();
                } else {
                    $this->notifyStateChanged();
                }
                $this->dragMode = $shift ? 'rotate' : 'pan';
            } else {
                $this->dragMode = $shift ? 'rotate' : 'pan';
            }

            $this->redraw();
            return;
        }

        if ($e->up === 1) {
            $this->dragMode = 'none';
            $this->updateHoverFromScreen($e->x, $e->y, $this->lastWidth, $this->lastHeight);
            $this->redraw();
            return;
        }

        if ($e->held !== 0 && $this->dragMode !== 'none') {
            $dx = $e->x - $this->dragStartX;
            $dy = $e->y - $this->dragStartY;

            if ($this->dragMode === 'rotate') {
                $rot = $this->dragOriginRot + ($dx * 0.5);
                $this->rotationDeg = $this->wrapDegrees($rot);
            } else {
                $this->offsetX = $this->dragOriginOffsetX + $dx;
                $this->offsetY = $this->dragOriginOffsetY + $dy;
            }

            $this->updateHoverFromScreen($e->x, $e->y, $this->lastWidth, $this->lastHeight);
            $this->notifyStateChanged();
            $this->redraw();
            return;
        }

        $this->updateHoverFromScreen($e->x, $e->y, $this->lastWidth, $this->lastHeight);
        $this->redraw();
    }

    public function mouseCrossed(bool $left): void
    {
        if (! $left) {
            return;
        }
        $this->hasMouse = false;
        $this->hoveredId = null;
        $this->dragMode = 'none';
        $this->redraw();
    }

    public function scroll(AreaScrollEvent $e): void
    {
        $delta = $e->deltaY !== 0.0 ? $e->deltaY : $e->deltaX;
        if ($delta === 0.0) {
            return;
        }

        if ($e->hasModifier(Modifiers::Shift)) {
            $this->rotationDeg = $this->wrapDegrees($this->rotationDeg + ($delta * 4.5));
        } elseif ($e->hasModifier(Modifiers::Alt)) {
            $this->skewX = max(-0.45, min(0.45, $this->skewX + ($delta * 0.025)));
        } else {
            $factor = 1.0 - ($delta * 0.06);
            $this->scale = max(0.25, min(2.50, $this->scale * $factor));
        }

        $w = $e->areaWidth > 0 ? $e->areaWidth : $this->lastWidth;
        $h = $e->areaHeight > 0 ? $e->areaHeight : $this->lastHeight;
        $this->mouseX = $e->x;
        $this->mouseY = $e->y;
        $this->hasMouse = true;
        $this->updateHoverFromScreen($e->x, $e->y, $w, $h);
        $this->notifyStateChanged();
        $this->redraw();
    }

    public function key(AreaKeyEvent $e): bool
    {
        if ($e->up) {
            return true;
        }

        $step = $e->hasModifier(Modifiers::Shift) ? 32.0 : 10.0;
        $handled = true;

        $ext = $e->extKey();
        if ($ext !== null) {
            match ($ext) {
                ExtKey::Left => $this->offsetX -= $step,
                ExtKey::Right => $this->offsetX += $step,
                ExtKey::Up => $this->offsetY -= $step,
                ExtKey::Down => $this->offsetY += $step,
                ExtKey::Escape => $this->resetTransform(),
                ExtKey::Home => $this->centerOffset(),
                ExtKey::PageUp => $this->scale = min(2.50, $this->scale + 0.10),
                ExtKey::PageDown => $this->scale = max(0.25, $this->scale - 0.10),
                default => $handled = false,
            };
        } else {
            $ch = strtolower($e->char());
            match ($ch) {
                'r' => $this->resetTransform(),
                ' ', "\t" => $this->cycleSelection(),
                't' => $this->cycleTheme(),
                'g' => $this->showGrid = ! $this->showGrid,
                'h' => $this->showHandles = ! $this->showHandles,
                'p' => $this->pivotOnSelected = ! $this->pivotOnSelected,
                '1', '2', '3', '4' => $this->themeIndex = (int) $ch - 1,
                '+', '=' => $this->scale = min(2.50, $this->scale + 0.10),
                '-' => $this->scale = max(0.25, $this->scale - 0.10),
                '[' => $this->rotationDeg = $this->wrapDegrees($this->rotationDeg - 5.0),
                ']' => $this->rotationDeg = $this->wrapDegrees($this->rotationDeg + 5.0),
                default => $handled = false,
            };
        }

        if ($handled) {
            $this->notifyStateChanged();
            $this->redraw();
        }

        return $handled;
    }

    private function centerOffset(): void
    {
        $this->offsetX = 0.0;
        $this->offsetY = 0.0;
    }

    private function wrapDegrees(float $deg): float
    {
        $wrapped = fmod($deg + 180.0, 360.0);
        if ($wrapped < 0.0) {
            $wrapped += 360.0;
        }
        return $wrapped - 180.0;
    }
};

$area = new Area($studio);

// --- Inspector Sidebar ----------------------------------------------------

$themeCombo = new Combobox();
foreach ($studio->themeNames() as $name) {
    $themeCombo->append($name);
}
$themeCombo->setSelected($studio->themeIndex);

$strokeCombo = new Combobox();
foreach ($studio->strokeStyleNames() as $name) {
    $strokeCombo->append($name);
}
$strokeCombo->setSelected($studio->strokeStyleIndex);

$capJoinCombo = new Combobox();
foreach ($studio->capJoinNames() as $name) {
    $capJoinCombo->append($name);
}
$capJoinCombo->setSelected($studio->capJoinIndex);

$rotLabel = new Label('');
$rotSlider = new Slider(-180, 180)->setHasToolTip(true);

$zoomLabel = new Label('');
$zoomSlider = new Slider(25, 250)->setHasToolTip(true);

$skewLabel = new Label('');
$skewSlider = new Slider(-45, 45)->setHasToolTip(true);

$widthLabel = new Label('');
$widthSlider = new Slider(1, 10)->setHasToolTip(true);

$gridCheck = new Checkbox('Grid & Axes')->setChecked($studio->showGrid);
$handlesCheck = new Checkbox('Bézier Handles')->setChecked($studio->showHandles);
$hudCheck = new Checkbox('Transform HUD')->setChecked($studio->showHud);
$pivotCheck = new Checkbox('Pivot on Selected')->setChecked($studio->pivotOnSelected);

$syncSidebar = static function () use (
    $studio,
    $themeCombo,
    $rotLabel,
    $rotSlider,
    $zoomLabel,
    $zoomSlider,
    $skewLabel,
    $skewSlider,
    $widthLabel,
    $widthSlider,
    $gridCheck,
    $handlesCheck,
    $hudCheck,
    $pivotCheck,
): void {
    $rotInt = (int) round($studio->rotationDeg);
    $zoomPct = (int) round($studio->scale * 100.0);
    $skewInt = (int) round($studio->skewX * 100.0);
    $widthVal = (int) round($studio->strokeWidth * 2.0);

    $themeCombo->setSelected($studio->themeIndex);
    $rotSlider->setValue($rotInt);
    $rotLabel->setText(sprintf('Rotation: %+d°', $rotInt));

    $zoomSlider->setValue($zoomPct);
    $zoomLabel->setText(sprintf('Zoom: %d%%', $zoomPct));

    $skewSlider->setValue($skewInt);
    $skewLabel->setText(sprintf('Skew X: %+.2f', $studio->skewX));

    $widthSlider->setValue(max(1, min(10, $widthVal)));
    $widthLabel->setText(sprintf('Stroke: %.1f px', $studio->strokeWidth));

    $gridCheck->setChecked($studio->showGrid);
    $handlesCheck->setChecked($studio->showHandles);
    $hudCheck->setChecked($studio->showHud);
    $pivotCheck->setChecked($studio->pivotOnSelected);
};

$studio->onStateChanged = $syncSidebar;
$syncSidebar();

// Wire sidebar controls -> delegate state -> fluent $area->queueRedrawAll()
$themeCombo->onSelected(static function (Combobox $cb) use ($studio, $area): void {
    $selected = $cb->selected();
    if ($selected >= 0) {
        $studio->themeIndex = $selected;
        $area->queueRedrawAll();
    }
});

$strokeCombo->onSelected(static function (Combobox $cb) use ($studio, $area): void {
    $selected = $cb->selected();
    if ($selected >= 0) {
        $studio->strokeStyleIndex = $selected;
        $area->queueRedrawAll();
    }
});

$capJoinCombo->onSelected(static function (Combobox $cb) use ($studio, $area): void {
    $selected = $cb->selected();
    if ($selected >= 0) {
        $studio->capJoinIndex = $selected;
        $area->queueRedrawAll();
    }
});

$rotSlider->onChanged(static function (Slider $s) use ($studio, $rotLabel, $area): void {
    $studio->rotationDeg = (float) $s->value();
    $rotLabel->setText(sprintf('Rotation: %+d°', $s->value()));
    $area->queueRedrawAll();
});

$zoomSlider->onChanged(static function (Slider $s) use ($studio, $zoomLabel, $area): void {
    $studio->scale = $s->value() / 100.0;
    $zoomLabel->setText(sprintf('Zoom: %d%%', $s->value()));
    $area->queueRedrawAll();
});

$skewSlider->onChanged(static function (Slider $s) use ($studio, $skewLabel, $area): void {
    $studio->skewX = $s->value() / 100.0;
    $skewLabel->setText(sprintf('Skew X: %+.2f', $studio->skewX));
    $area->queueRedrawAll();
});

$widthSlider->onChanged(static function (Slider $s) use ($studio, $widthLabel, $area): void {
    $studio->strokeWidth = $s->value() * 0.5;
    $widthLabel->setText(sprintf('Stroke: %.1f px', $studio->strokeWidth));
    $area->queueRedrawAll();
});

$gridCheck->onToggled(static function (Checkbox $c) use ($studio, $area): void {
    $studio->showGrid = $c->checked();
    $area->queueRedrawAll();
});

$handlesCheck->onToggled(static function (Checkbox $c) use ($studio, $area): void {
    $studio->showHandles = $c->checked();
    $area->queueRedrawAll();
});

$hudCheck->onToggled(static function (Checkbox $c) use ($studio, $area): void {
    $studio->showHud = $c->checked();
    $area->queueRedrawAll();
});

$pivotCheck->onToggled(static function (Checkbox $c) use ($studio, $area): void {
    $studio->pivotOnSelected = $c->checked();
    $area->queueRedrawAll();
});

$resetBtn = new Button('Reset Transform (R)')->onClicked(static function () use ($studio, $area): void {
    $studio->resetTransform();
    $area->queueRedrawAll();
});

$cycleBtn = new Button('Cycle Selection (Tab)')->onClicked(static function () use ($studio, $area): void {
    $studio->cycleSelection();
    $area->queueRedrawAll();
});

$poseBtn = new Button('Demo Pose')->onClicked(static function () use ($studio, $area): void {
    $studio->applyDemoPose();
    $area->queueRedrawAll();
});

$sidebar = new Box(padded: true)
    ->append(new Label('PALETTE & STROKE'))
    ->append($themeCombo)
    ->append($strokeCombo)
    ->append($capJoinCombo)
    ->append(new Separator())
    ->append(new Label('AFFINE MATRIX'))
    ->append($rotLabel)
    ->append($rotSlider)
    ->append($zoomLabel)
    ->append($zoomSlider)
    ->append($skewLabel)
    ->append($skewSlider)
    ->append($widthLabel)
    ->append($widthSlider)
    ->append(new Separator())
    ->append(new Label('OVERLAYS'))
    ->append($gridCheck)
    ->append($handlesCheck)
    ->append($hudCheck)
    ->append($pivotCheck)
    ->append(new Separator())
    ->append($poseBtn)
    ->append($cycleBtn)
    ->append($resetBtn);

$inspector = new Group('Inspector')
    ->setMargined(true)
    ->setChild($sidebar);

$root = Box::horizontal()
    ->appendStretchy($area->queueRedrawAll())
    ->append(Separator::vertical())
    ->append($inspector);

$window = new Window('2D Vector & Transform Studio', 1180, 740);
$window->setChild($root);
if (PHP_OS_FAMILY === 'Darwin') {
    $window->centered();
}
$window->run();
