<?php

declare(strict_types=1);

/**
 * Floating Desk Notes — a multi-window sticky note utility showcasing libui's
 * v0.9.0 desktop application primitives:
 *
 *   • Full Menu + MenuItem API built BEFORE any Window (appendItem,
 *     appendCheckItem, appendPreferencesItem, appendAboutItem with inline
 *     $onClicked callbacks, appendSeparator, and appendQuitItem without onClicked)
 *   • Multi-window App::new() lifecycle with composed Window::onClosing() veto,
 *     Window::onClose() cleanup, and App::onShouldQuit() guard
 *   • Custom floating window chrome: setBorderless() / borderless(),
 *     setKeepAbove() / keepAbove(), setCornerStyle() / cornerStyle() across
 *     None / Rounded / RoundedSmall, setShadow() / shadow(), live
 *     setTitlebar(?Control) toggle (including clearing with null), and
 *     setContentSize() / contentSize() size presets
 *   • Dialogs::for($window) for msgBox, openFile, saveFile, and error alerts
 *   • Utils\Clipboard::copy() & paste() for round-tripping notes
 *   • Loop::isRunning(), Loop::defer(), and Loop::repeat() driving a live
 *     word-count, geometry, and auto-snapshot pulse indicator
 *
 *   php examples/sticky-notes.php
 */

require __DIR__ . '/../vendor/autoload.php';

use Libui\App;
use Libui\Area;
use Libui\AreaDelegate;
use Libui\Box;
use Libui\Button;
use Libui\Checkbox;
use Libui\Color;
use Libui\Combobox;
use Libui\Dialogs;
use Libui\Draw\DrawContext;
use Libui\Draw\Params\AreaDrawParams;
use Libui\Draw\Params\AreaMouseEvent;
use Libui\Draw\Path;
use Libui\Draw\StrokeParams;
use Libui\Entry;
use Libui\Ffi;
use Libui\Form;
use Libui\Generated\Enum\DrawTextAlign;
use Libui\Generated\Enum\TextWeight;
use Libui\Generated\Enum\WindowCornerStyle;
use Libui\Group;
use Libui\Label;
use Libui\Loop;
use Libui\Menu;
use Libui\MenuItem;
use Libui\MultilineEntry;
use Libui\Separator;
use Libui\Text\FontDescriptor;
use Libui\Utils\Clipboard;
use Libui\Window;

/**
 * Multi-window Floating Desk Notes application.
 *
 * Strictly observes libui's menu ordering invariant: every Menu and MenuItem is
 * built in buildMenus() before buildWindows() constructs any Window.
 */
$deskNotes = new class {
    /** @var array<string, array{int, int}> */
    private const array SIZE_PRESETS = [
        'Compact' => [280, 240],
        'Medium' => [360, 320],
        'Wide' => [480, 360],
    ];

    /** @var list<WindowCornerStyle> */
    private const array CORNER_STYLES = [
        WindowCornerStyle::None,
        WindowCornerStyle::Rounded,
        WindowCornerStyle::RoundedSmall,
    ];

    /**
     * Named paper palettes for the floating sticky note surface.
     *
     * @var list<array{
     *     name: string,
     *     paper: string,
     *     strip: string,
     *     rule: string,
     *     title: string,
     *     body: string,
     *     muted: string,
     *     fold: string,
     *     foldBack: string,
     *     badgeBg: string,
     * }>
     */
    private const array THEMES = [
        [
            'name' => 'Butter Yellow',
            'paper' => '#FEF3C7',
            'strip' => '#F59E0B',
            'rule' => '#F3DE96',
            'title' => '#451A03',
            'body' => '#78350F',
            'muted' => '#92400E',
            'fold' => '#FDE68A',
            'foldBack' => '#D97706',
            'badgeBg' => '#FDE68A',
        ],
        [
            'name' => 'Mint Leaf',
            'paper' => '#DCFCE7',
            'strip' => '#10B981',
            'rule' => '#BBF7D0',
            'title' => '#064E3B',
            'body' => '#065F46',
            'muted' => '#047857',
            'fold' => '#A7F3D0',
            'foldBack' => '#059669',
            'badgeBg' => '#BBF7D0',
        ],
        [
            'name' => 'Sky Mist',
            'paper' => '#DBEAFE',
            'strip' => '#3B82F6',
            'rule' => '#BFDBFE',
            'title' => '#1E3A8A',
            'body' => '#1E40AF',
            'muted' => '#2563EB',
            'fold' => '#93C5FD',
            'foldBack' => '#1D4ED8',
            'badgeBg' => '#BFDBFE',
        ],
        [
            'name' => 'Rose Blush',
            'paper' => '#FCE7F3',
            'strip' => '#EC4899',
            'rule' => '#FBCFE8',
            'title' => '#831843',
            'body' => '#9D174D',
            'muted' => '#BE185D',
            'fold' => '#F9A8D4',
            'foldBack' => '#DB2777',
            'badgeBg' => '#FBCFE8',
        ],
        [
            'name' => 'Slate Night',
            'paper' => '#1E293B',
            'strip' => '#38BDF8',
            'rule' => '#334155',
            'title' => '#F8FAFC',
            'body' => '#CBD5E1',
            'muted' => '#94A3B8',
            'fold' => '#475569',
            'foldBack' => '#0F172A',
            'badgeBg' => '#334155',
        ],
    ];

    private const string DEFAULT_TITLE = 'Sprint Desk Note';
    private const string DEFAULT_BODY = "- Ship v0.9.0 floating window chrome\n- Test borderless + rounded corners\n- Toggle custom titlebar drag handle\n- Try closing while unsaved protection is on\n\nTip: click the folded corner below to switch paper themes.";

    // Menu items created before any Window so UI checkboxes and menu checks stay synced.
    private MenuItem $menuKeepAbove;
    private MenuItem $menuBorderless;
    private MenuItem $menuShadow;
    private MenuItem $menuTitlebar;
    private MenuItem $menuProtect;

    // Windows & floating sticky note controls.
    private Window $manager;
    private Window $sticky;
    private Area $stickyArea;
    private AreaDelegate $canvas;

    // Manager editor & chrome controls.
    private Entry $titleEntry;
    private Combobox $themeCombo;
    private MultilineEntry $bodyEntry;
    private Checkbox $keepAboveCheck;
    private Checkbox $borderlessCheck;
    private Checkbox $shadowCheck;
    private Checkbox $titlebarCheck;
    private Checkbox $protectCheck;
    private Combobox $cornerCombo;
    private Label $statusLabel;

    // Application state.
    private int $themeIndex = 0;
    private string $canvasBarLabel = '';
    private string $canvasTitle = self::DEFAULT_TITLE;
    private string $canvasBody = self::DEFAULT_BODY;
    private string $canvasFooter = '';
    private WindowCornerStyle $cornerStyle = WindowCornerStyle::Rounded;
    private bool $keepAbove = true;
    private bool $borderless = true;
    private bool $shadow = true;
    private bool $titlebarEnabled = true;
    private bool $protectUnsaved = true;
    private bool $dirty = true;
    private bool $managerClosed = false;
    private bool $stickyClosed = false;
    private ?int $pulseTimerId = null;
    private int $pulseTicks = 0;
    private int $secondsSinceEdit = 0;
    private string $lastNotice = 'Ready';
    private ?string $lastFilePath = null;

    public function run(): void
    {
        Ffi::init();

        // 1. Build ALL menus and menu items FIRST — before constructing any Window.
        $this->buildMenus();

        // 2. Construct the Main Notes Manager and Floating Sticky Note windows.
        $this->buildWindows();

        // 3. Schedule event-loop work (runs once App::run() enters Ffi::main()).
        $this->startLoopMonitors();

        // 4. Hand both windows to App::new() with an app-level should-quit guard.
        App::new()
            ->window($this->manager)
            ->window($this->sticky)
            ->onShouldQuit($this->handleShouldQuit(...))
            ->run();
    }

    private function buildMenus(): void
    {
        $fileMenu = new Menu('File');
        $fileMenu->appendItem('New Note', function (MenuItem $item): void {
            $this->resetNote();
        });
        $fileMenu->appendItem('Import Note…', function (MenuItem $item): void {
            $this->importNote();
        });
        $fileMenu->appendItem('Export Note…', function (MenuItem $item): void {
            $this->exportNote();
        });
        $fileMenu->appendSeparator();
        $fileMenu->appendItem('Mark Note as Saved', function (MenuItem $item): void {
            $this->markSaved('Marked as saved');
        });
        $fileMenu->appendSeparator();
        $fileMenu->appendPreferencesItem(function (MenuItem $item): void {
            $this->showPreferencesDialog();
        });
        // Quit must NEVER have onClicked() attached; App::onShouldQuit() handles it.
        $fileMenu->appendQuitItem();

        $editMenu = new Menu('Edit');
        $editMenu->appendItem('Copy Note to Clipboard', function (MenuItem $item): void {
            $this->copyNoteToClipboard();
        });
        $editMenu->appendItem('Paste from Clipboard', function (MenuItem $item): void {
            $this->pasteFromClipboard();
        });
        $editMenu->appendSeparator();
        $editMenu->appendItem('Insert Timestamp', function (MenuItem $item): void {
            $this->insertTimestamp();
        });

        $stickyMenu = new Menu('Sticky');
        $this->menuKeepAbove = $stickyMenu->appendCheckItem('Pin Always on Top', function (MenuItem $item): void {
            $this->applyKeepAbove($item->checked());
        });
        $this->menuKeepAbove->setChecked($this->keepAbove);

        $this->menuBorderless = $stickyMenu->appendCheckItem('Borderless Chrome', function (MenuItem $item): void {
            $this->applyBorderless($item->checked());
        });
        $this->menuBorderless->setChecked($this->borderless);

        $this->menuShadow = $stickyMenu->appendCheckItem('Drop Shadow', function (MenuItem $item): void {
            $this->applyShadow($item->checked());
        });
        $this->menuShadow->setChecked($this->shadow);

        $this->menuTitlebar = $stickyMenu->appendCheckItem('Draggable Custom Titlebar', function (MenuItem $item): void {
            $this->applyTitlebar($item->checked());
        });
        $this->menuTitlebar->setChecked($this->titlebarEnabled);

        $stickyMenu->appendSeparator();

        $this->menuProtect = $stickyMenu->appendCheckItem('Protect Unsaved on Close', function (MenuItem $item): void {
            $this->applyProtectUnsaved($item->checked());
        });
        $this->menuProtect->setChecked($this->protectUnsaved);

        $stickyMenu->appendSeparator();

        foreach (self::SIZE_PRESETS as $name => [$width, $height]) {
            $stickyMenu->appendItem("Size: {$name} ({$width}×{$height})", function (MenuItem $item) use ($name, $width, $height): void {
                $this->applySizePreset($name, $width, $height);
            });
        }

        $helpMenu = new Menu('Help');
        $helpMenu->appendAboutItem(function (MenuItem $item): void {
            $this->showAboutDialog();
        });
    }

    private function buildWindows(): void
    {
        // Primary window: Notes Manager (hasMenubar: true, drives App lifetime).
        $this->manager = new Window('Floating Desk Notes — Manager', 580, 560, hasMenubar: true);
        $this->manager->setMargined(true);

        // Secondary window: Floating Sticky Note preview with custom chrome.
        [$defaultW, $defaultH] = self::SIZE_PRESETS['Medium'];
        $this->sticky = new Window('Floating Note', $defaultW, $defaultH, hasMenubar: false);
        $this->sticky
            ->setResizeable(true)
            ->setBorderless($this->borderless)
            ->setKeepAbove($this->keepAbove)
            ->setCornerStyle(WindowCornerStyle::Rounded)
            ->setShadow($this->shadow);

        $this->buildStickyWindowContents();
        $this->buildManagerWindowContents();
        $this->wireLifecycleHandlers();

        // Automatic screen detection uses CoreGraphics on macOS only.
        if (PHP_OS_FAMILY === 'Darwin') {
            $this->manager->centered();
            [$mx, $my] = $this->manager->position();
            [$mw] = $this->manager->contentSize();
            $this->sticky->setPosition($mx + $mw + 24, $my);
        }

        $this->syncStickyView();
        $this->updateStatusLine();
    }

    private function buildStickyWindowContents(): void
    {
        $this->canvas = $this->createPaperCanvas();

        // Render the entire borderless rounded sticky note inside a single opaque
        // Area (including its themed header drag bar and pill actions) so macOS
        // rounded corners (which use a clear NSWindow background) never expose
        // transparent strips behind native controls.
        $this->stickyArea = new Area($this->canvas);

        $this->sticky->setChild($this->stickyArea);
        $this->sticky->setTitlebar($this->titlebarEnabled ? $this->stickyArea : null);
    }

    /**
     * Build the custom-drawn sticky-note surface delegate.
     *
     * Renders a cohesive themed titlebar strip with interactive Unpin/Copy pills,
     * warm paper themes, wrapped note typography, a live chrome/status footer,
     * and a clickable bottom-right folded corner that cycles through themes.
     */
    private function createPaperCanvas(): AreaDelegate
    {
        $snapshot = $this->canvasSnapshot(...);
        $onCycleTheme = $this->cycleTheme(...);
        $onTogglePin = function (): void {
            $this->applyKeepAbove(! $this->keepAbove);
        };
        $onCopy = $this->copyNoteToClipboard(...);

        $sansFamily = self::resolveSansFamily();

        return new class($sansFamily, $snapshot, $onCycleTheme, $onTogglePin, $onCopy) extends AreaDelegate {
            private const float HEADER_HEIGHT = 36.0;
            private const float FOOTER_HEIGHT = 30.0;
            private const float FOLD_SIZE = 22.0;
            private const float PILL_HEIGHT = 22.0;
            private const float PILL_GAP = 6.0;
            private const float COPY_PILL_W = 46.0;
            private const float PIN_PILL_W = 50.0;

            /**
             * @param \Closure(): array{
             *     barLabel: string,
             *     title: string,
             *     body: string,
             *     footer: string,
             *     dirty: bool,
             *     keepAbove: bool,
             *     titlebarEnabled: bool,
             *     cornerRadius: float,
             *     theme: array{
             *         name: string,
             *         paper: string,
             *         strip: string,
             *         rule: string,
             *         title: string,
             *         body: string,
             *         muted: string,
             *         fold: string,
             *         foldBack: string,
             *         badgeBg: string,
             *     },
             * } $snapshot
             * @param \Closure(): void $onCycleTheme
             * @param \Closure(): void $onTogglePin
             * @param \Closure(): void $onCopy
             */
            public function __construct(
                private readonly string $fontFamily,
                private readonly \Closure $snapshot,
                private readonly \Closure $onCycleTheme,
                private readonly \Closure $onTogglePin,
                private readonly \Closure $onCopy,
            ) {}

            public function draw(DrawContext $ctx, AreaDrawParams $p): void
            {
                $w = max(1.0, $p->areaWidth);
                $h = max(1.0, $p->areaHeight);
                $state = ($this->snapshot)();
                $theme = $state['theme'];

                $paper = Color::hex($theme['paper']);
                $strip = Color::hex($theme['strip']);
                $rule = Color::hex($theme['rule']);
                $titleColor = Color::hex($theme['title']);
                $bodyColor = Color::hex($theme['body']);
                $muted = Color::hex($theme['muted']);
                $fold = Color::hex($theme['fold']);
                $foldBack = Color::hex($theme['foldBack']);
                $badgeBg = Color::hex($theme['badgeBg']);

                // Full-bleed paper surface.
                $ctx->fillRect(0.0, 0.0, $w, $h, $paper);

                // Custom themed draggable header strip.
                $ctx->fillRect(0.0, 0.0, $w, self::HEADER_HEIGHT, $badgeBg->withAlpha(0.88));
                $ctx->fillRect(0.0, 0.0, $w, 3.0, $strip);
                $ctx->fillRect(0.0, self::HEADER_HEIGHT, $w, 1.0, $rule);

                [$pinRect, $copyRect] = $this->headerPillRects($w);

                // Header drag-bar label (clamped cleanly left of action pills).
                $labelMaxW = max(60.0, $pinRect[0] - 18.0);
                $ctx->drawString(
                    self::sanitizeUtf8($state['barLabel']),
                    new FontDescriptor($this->fontFamily, 11.0, TextWeight::Medium),
                    $titleColor,
                    12.0,
                    11.0,
                    $labelMaxW,
                );

                // Header action pills (Pin/Unpin and Copy).
                $pillFont = new FontDescriptor($this->fontFamily, 10.5, TextWeight::Medium);
                $this->drawHeaderPill($ctx, $pinRect, $state['keepAbove'] ? 'Unpin' : 'Pin', $paper, $strip->withAlpha(0.55), $titleColor, $pillFont);
                $this->drawHeaderPill($ctx, $copyRect, 'Copy', $paper, $strip->withAlpha(0.55), $titleColor, $pillFont);

                // Subtle vertical left margin accent inside the note body.
                $contentTop = self::HEADER_HEIGHT + 1.0;
                $contentBottom = $h - self::FOOTER_HEIGHT - 8.0;
                $ctx->fillRect(10.0, $contentTop + 10.0, 2.0, max(0.0, $contentBottom - $contentTop - 14.0), $strip->withAlpha(0.28));

                // Title header + divider.
                $titleY = $contentTop + 12.0;
                $cleanTitle = self::sanitizeUtf8($state['title'] !== '' ? $state['title'] : 'Untitled Note');
                $ctx->drawString(
                    $cleanTitle,
                    new FontDescriptor($this->fontFamily, 16.0, TextWeight::Bold),
                    $titleColor,
                    20.0,
                    $titleY,
                    max(80.0, $w - 38.0),
                );
                $dividerY = $titleY + 28.0;
                $ctx->fillRect(20.0, $dividerY, max(0.0, $w - 38.0), 1.5, $strip->withAlpha(0.45));

                // Clipped note body so long notes never overwrite the footer band.
                $hasBody = $state['body'] !== '';
                $bodyText = self::sanitizeUtf8($hasBody ? $state['body'] : 'Type in the Notes Manager to update this floating note live…');
                $bodyTop = $dividerY + 8.0;
                $bodyHeight = max(0.0, $contentBottom - $bodyTop);
                if ($bodyHeight > 12.0) {
                    $ctx->save();
                    $clip = new Path();
                    try {
                        $clip->rect(18.0, $bodyTop, max(0.0, $w - 34.0), $bodyHeight);
                        $clip->end();
                        $ctx->clip($clip);
                        $ctx->drawString(
                            $bodyText,
                            new FontDescriptor($this->fontFamily, 12.0),
                            $hasBody ? $bodyColor : $muted,
                            20.0,
                            $bodyTop + 2.0,
                            max(80.0, $w - 38.0),
                        );
                    } finally {
                        $clip->free();
                        $ctx->restore();
                    }
                }

                // Footer bar with live chrome/status summary (clipped to a single clean row).
                $footerY = $h - self::FOOTER_HEIGHT;
                $ctx->fillRect(0.0, $footerY, $w, self::FOOTER_HEIGHT, $badgeBg->withAlpha(0.82));
                $ctx->fillRect(0.0, $footerY, $w, 1.0, $rule);

                $dotColor = $state['dirty'] ? $strip : $muted;
                $ctx->fillCircle(12.0, $footerY + (self::FOOTER_HEIGHT / 2.0), 3.2, $dotColor);

                $footerMaxW = max(60.0, $w - self::FOLD_SIZE - 20.0);
                $ctx->save();
                $footerClip = new Path();
                try {
                    $footerClip->rect(20.0, $footerY + 2.0, $footerMaxW, self::FOOTER_HEIGHT - 4.0);
                    $footerClip->end();
                    $ctx->clip($footerClip);
                    $ctx->drawString(
                        self::sanitizeUtf8($state['footer']),
                        new FontDescriptor($this->fontFamily, 8.5),
                        $muted,
                        20.0,
                        $footerY + 8.5,
                        1000.0,
                    );
                } finally {
                    $footerClip->free();
                    $ctx->restore();
                }

                // Decorative folded corner in the bottom-right (click to cycle paper theme).
                $foldX = $w - self::FOLD_SIZE;
                $foldY = $h - self::FOLD_SIZE;
                $ctx->fillPath($foldBack->withAlpha(0.28), static function (Path $path) use ($w, $h, $foldX, $foldY): void {
                    $path->newFigure($foldX, $h);
                    $path->lineTo($w, $foldY);
                    $path->lineTo($w, $h);
                    $path->closeFigure();
                });
                $ctx->fillPath($fold, static function (Path $path) use ($w, $h, $foldX, $foldY): void {
                    $path->newFigure($foldX, $h);
                    $path->lineTo($foldX, $foldY);
                    $path->lineTo($w, $foldY);
                    $path->closeFigure();
                });

                // Subtle perimeter border matching the window's active corner radius.
                $radius = $state['cornerRadius'];
                if ($radius > 0.0) {
                    $ctx->strokeRoundedRect(0.5, 0.5, max(1.0, $w - 1.0), max(1.0, $h - 1.0), $radius, $rule, StrokeParams::solid(1.0));
                } else {
                    $ctx->strokeRect(0.5, 0.5, max(1.0, $w - 1.0), max(1.0, $h - 1.0), $rule, StrokeParams::solid(1.0));
                }
            }

            public function mouse(AreaMouseEvent $e): void
            {
                if ($e->down !== 1) {
                    return;
                }

                [$pinRect, $copyRect] = $this->headerPillRects($e->areaWidth);
                if (self::pointInRect($e->x, $e->y, $pinRect)) {
                    ($this->onTogglePin)();
                    return;
                }
                if (self::pointInRect($e->x, $e->y, $copyRect)) {
                    ($this->onCopy)();
                    return;
                }

                $inFold = $e->x >= ($e->areaWidth - self::FOLD_SIZE - 8.0) && $e->y >= ($e->areaHeight - self::FOLD_SIZE - 8.0);
                if ($inFold) {
                    ($this->onCycleTheme)();
                    return;
                }

                $state = ($this->snapshot)();
                if ($state['titlebarEnabled'] && $e->y <= self::HEADER_HEIGHT) {
                    $this->area()?->beginUserWindowMove();
                }
            }

            /**
             * @return array{array{float, float, float, float}, array{float, float, float, float}}
             */
            private function headerPillRects(float $width): array
            {
                $pillY = 8.0;
                $copyX = max(12.0, $width - 10.0 - self::COPY_PILL_W);
                $pinX = max(12.0, $copyX - self::PILL_GAP - self::PIN_PILL_W);

                return [
                    [$pinX, $pillY, self::PIN_PILL_W, self::PILL_HEIGHT],
                    [$copyX, $pillY, self::COPY_PILL_W, self::PILL_HEIGHT],
                ];
            }

            /** @param array{float, float, float, float} $rect */
            private function drawHeaderPill(
                DrawContext $ctx,
                array $rect,
                string $label,
                Color $fill,
                Color $stroke,
                Color $textColor,
                FontDescriptor $font,
            ): void {
                [$x, $y, $w, $h] = $rect;
                $ctx->fillRoundedRect($x, $y, $w, $h, 6.0, $fill->withAlpha(0.85));
                $ctx->strokeRoundedRect($x, $y, $w, $h, 6.0, $stroke, StrokeParams::solid(1.0));
                $ctx->drawString($label, $font, $textColor, $x, $y + 4.0, $w, DrawTextAlign::Center);
            }

            /** @param array{float, float, float, float} $rect */
            private static function pointInRect(float $px, float $py, array $rect): bool
            {
                return $px >= $rect[0] && $px <= ($rect[0] + $rect[2]) && $py >= $rect[1] && $py <= ($rect[1] + $rect[3]);
            }

            /** Ensure text handed to AttributedString is always valid UTF-8 without NUL bytes. */
            private static function sanitizeUtf8(string $text): string
            {
                $clean = str_replace("\0", '', $text);
                if (preg_match('//u', $clean) === 1) {
                    return $clean;
                }

                return preg_replace('/[\x80-\xFF]/', '?', $clean) ?? '';
            }
        };
    }

    /**
     * @return array{
     *     barLabel: string,
     *     title: string,
     *     body: string,
     *     footer: string,
     *     dirty: bool,
     *     keepAbove: bool,
     *     titlebarEnabled: bool,
     *     cornerRadius: float,
     *     theme: array{
     *         name: string,
     *         paper: string,
     *         strip: string,
     *         rule: string,
     *         title: string,
     *         body: string,
     *         muted: string,
     *         fold: string,
     *         foldBack: string,
     *         badgeBg: string,
     *     },
     * }
     */
    private function canvasSnapshot(): array
    {
        $radius = match ($this->cornerStyle) {
            WindowCornerStyle::Rounded => 10.0,
            WindowCornerStyle::RoundedSmall => 6.0,
            WindowCornerStyle::None => 0.0,
        };

        return [
            'barLabel' => $this->canvasBarLabel,
            'title' => $this->canvasTitle,
            'body' => $this->canvasBody,
            'footer' => $this->canvasFooter,
            'dirty' => $this->dirty,
            'keepAbove' => $this->keepAbove,
            'titlebarEnabled' => $this->titlebarEnabled,
            'cornerRadius' => $radius,
            'theme' => self::THEMES[$this->themeIndex] ?? self::THEMES[0],
        ];
    }

    private function cycleTheme(): void
    {
        $next = ($this->themeIndex + 1) % count(self::THEMES);
        $this->themeCombo->setSelected($next);
        $this->applyTheme($next);
    }

    private function buildManagerWindowContents(): void
    {
        // --- Group 1: Note Content -------------------------------------------
        $this->titleEntry = new Entry();
        $this->titleEntry->setPlaceholder('Give your desk note a title…');
        $this->titleEntry->setText(self::DEFAULT_TITLE);
        $this->titleEntry->onChanged(function (): void {
            $this->markDirty('Edited title');
            $this->syncStickyView();
        });

        $this->themeCombo = new Combobox();
        foreach (self::THEMES as $theme) {
            $this->themeCombo->append($theme['name']);
        }
        $this->themeCombo->setSelected(0);
        $this->themeCombo->onSelected(function (Combobox $combo): void {
            $selected = $combo->selected();
            if ($selected >= 0) {
                $this->applyTheme($selected);
            }
        });

        $metaForm = new Form(padded: true)
            ->append('Note Title', $this->titleEntry)
            ->append('Paper Theme', $this->themeCombo);

        $this->bodyEntry = new MultilineEntry();
        $this->bodyEntry->setText(self::DEFAULT_BODY);
        $this->bodyEntry->onChanged(function (): void {
            $this->markDirty('Typing…');
            $this->syncStickyView();
        });

        $copyBtn = new Button('Copy Note');
        $copyBtn->onClicked(function (): void {
            $this->copyNoteToClipboard();
        });

        $pasteBtn = new Button('Paste Clipboard');
        $pasteBtn->onClicked(function (): void {
            $this->pasteFromClipboard();
        });

        $importBtn = new Button('Import…');
        $importBtn->onClicked(function (): void {
            $this->importNote();
        });

        $exportBtn = new Button('Export…');
        $exportBtn->onClicked(function (): void {
            $this->exportNote();
        });

        $saveFlagBtn = new Button('Mark Saved');
        $saveFlagBtn->onClicked(function (): void {
            $this->markSaved('Marked as saved');
        });

        $actionBar = Box::horizontal(padded: true)
            ->append($copyBtn)
            ->append($pasteBtn)
            ->append($importBtn)
            ->append($exportBtn)
            ->append($saveFlagBtn);

        $noteBox = new Box(padded: true)
            ->append($metaForm)
            ->appendStretchy($this->bodyEntry)
            ->append($actionBar);

        $noteGroup = new Group('Note Content', margined: true);
        $noteGroup->setChild($noteBox);

        // --- Group 2: Floating Note Chrome & Geometry ------------------------
        $this->keepAboveCheck = new Checkbox('Always on Top');
        $this->keepAboveCheck->setChecked($this->keepAbove);
        $this->keepAboveCheck->onToggled(function (Checkbox $cb): void {
            $this->applyKeepAbove($cb->checked());
        });

        $this->borderlessCheck = new Checkbox('Borderless');
        $this->borderlessCheck->setChecked($this->borderless);
        $this->borderlessCheck->onToggled(function (Checkbox $cb): void {
            $this->applyBorderless($cb->checked());
        });

        $this->shadowCheck = new Checkbox('Drop Shadow');
        $this->shadowCheck->setChecked($this->shadow);
        $this->shadowCheck->onToggled(function (Checkbox $cb): void {
            $this->applyShadow($cb->checked());
        });

        $this->titlebarCheck = new Checkbox('Custom Draggable Titlebar');
        $this->titlebarCheck->setChecked($this->titlebarEnabled);
        $this->titlebarCheck->onToggled(function (Checkbox $cb): void {
            $this->applyTitlebar($cb->checked());
        });

        $this->protectCheck = new Checkbox('Protect Unsaved on Close');
        $this->protectCheck->setChecked($this->protectUnsaved);
        $this->protectCheck->onToggled(function (Checkbox $cb): void {
            $this->applyProtectUnsaved($cb->checked());
        });

        $chromeRowA = Box::horizontal(padded: true)
            ->append($this->keepAboveCheck)
            ->append($this->borderlessCheck)
            ->append($this->shadowCheck);

        $chromeRowB = Box::horizontal(padded: true)
            ->append($this->titlebarCheck)
            ->append($this->protectCheck);

        $this->cornerCombo = new Combobox();
        $this->cornerCombo
            ->append('None (Square)')
            ->append('Rounded')
            ->append('Rounded Small')
            ->setSelected(1)
            ->onSelected(function (Combobox $combo): void {
                $style = self::CORNER_STYLES[$combo->selected()] ?? WindowCornerStyle::Rounded;
                $this->applyCornerStyle($style);
            });

        $sizeButtons = Box::horizontal(padded: true);
        foreach (self::SIZE_PRESETS as $name => [$width, $height]) {
            $btn = new Button("{$name} ({$width}×{$height})");
            $btn->onClicked(function () use ($name, $width, $height): void {
                $this->applySizePreset($name, $width, $height);
            });
            $sizeButtons->append($btn);
        }

        $chromeForm = new Form(padded: true)
            ->append('Corner Style', $this->cornerCombo)
            ->append('Note Size', $sizeButtons);

        $chromeBox = new Box(padded: true)
            ->append($chromeRowA)
            ->append($chromeRowB)
            ->append($chromeForm);

        $chromeGroup = new Group('Floating Note Chrome', margined: true);
        $chromeGroup->setChild($chromeBox);

        // --- Live Status Footer ----------------------------------------------
        $this->statusLabel = new Label('Starting event loop…');

        $root = new Box(padded: true)
            ->appendStretchy($noteGroup)
            ->append($chromeGroup)
            ->append(new Separator())
            ->append($this->statusLabel);

        $this->manager->setChild($root);
    }

    private function wireLifecycleHandlers(): void
    {
        // Track manual resizes on the floating note window so the size badge updates live.
        $this->sticky->onContentSizeChanged(function (): void {
            $this->syncStickyView();
            $this->updateStatusLine();
        });

        // Composed onClosing() veto on the floating sticky window.
        $this->sticky->onClosing(function (Window $win): bool {
            if ($this->protectUnsaved && $this->dirty) {
                Dialogs::for($win)->msgBox(
                    'Unsaved Note Protected',
                    'Closing the floating note was vetoed by Window::onClosing(). Export the note, click "Mark Saved", or uncheck "Protect Unsaved on Close" first.',
                );
                $this->announceDeferred('Close vetoed by sticky onClosing()');

                return false;
            }

            return true;
        });

        // Cleanup when the floating sticky window actually closes.
        $this->sticky->onClose(function (): void {
            $this->stickyClosed = true;
            if (! $this->managerClosed && ! $this->manager->isDestroyed()) {
                $this->lastNotice = 'Floating note closed (onClose cleanup ran)';
                $this->updateStatusLine();
            }
        });

        // Composed onClosing() veto on the primary Notes Manager window.
        $this->manager->onClosing(function (Window $win): bool {
            if ($this->protectUnsaved && $this->dirty) {
                Dialogs::for($win)->msgBox(
                    'Unsaved Changes',
                    'Your note has unsaved changes. Export it, click "Mark Saved", or uncheck "Protect Unsaved on Close" before closing.',
                );
                $this->announceDeferred('Exit vetoed by manager onClosing()');

                return false;
            }

            return true;
        });

        // Cancel repeating loop timers cleanly before shutdown.
        $this->manager->onClose(function (): void {
            $this->managerClosed = true;
            if ($this->pulseTimerId !== null) {
                Loop::cancel($this->pulseTimerId);
                $this->pulseTimerId = null;
            }
        });
    }

    private function handleShouldQuit(): bool
    {
        if ($this->protectUnsaved && $this->dirty) {
            if (! $this->managerClosed && ! $this->manager->isDestroyed()) {
                Dialogs::for($this->manager)->msgBox(
                    'Quit Vetoed — Unsaved Note',
                    'App::onShouldQuit() blocked Quit because the note has unsaved changes. Click "Mark Saved", export the note, or disable close protection.',
                );
                $this->announceDeferred('Quit vetoed by App::onShouldQuit()');
            }

            return false;
        }

        return true;
    }

    private function startLoopMonitors(): void
    {
        // Confirm on the first loop tick that Loop::isRunning() is live.
        Loop::defer(function (): void {
            if ($this->managerClosed || $this->manager->isDestroyed()) {
                return;
            }
            $this->lastNotice = Loop::isRunning() ? 'Event loop live' : 'Loop idle';
            $this->updateStatusLine();
        });

        // 1-second heartbeat driving the pulse dot, word count, and auto-snapshot indicator.
        $this->pulseTimerId = Loop::repeat(1000, function (): bool {
            if ($this->managerClosed || $this->manager->isDestroyed() || ! Loop::isRunning()) {
                return false;
            }

            $this->pulseTicks++;
            if ($this->dirty) {
                $this->secondsSinceEdit++;
            }

            $this->updateStatusLine();

            return true;
        });
    }

    // --- Chrome & Geometry Actions -------------------------------------------

    private function isStickyAlive(): bool
    {
        if ($this->stickyClosed || $this->sticky->isDestroyed()) {
            $this->announceDeferred('Floating note window was closed');

            return false;
        }

        return true;
    }

    private function applyKeepAbove(bool $enabled): void
    {
        if (! $this->isStickyAlive()) {
            $this->keepAboveCheck->setChecked($this->keepAbove);
            $this->menuKeepAbove->setChecked($this->keepAbove);

            return;
        }
        $this->sticky->setKeepAbove($enabled);
        $actual = $this->sticky->keepAbove();
        $this->keepAbove = $actual;
        $this->keepAboveCheck->setChecked($actual);
        $this->menuKeepAbove->setChecked($actual);
        $this->syncStickyView();
        $this->announceDeferred($actual ? 'Pinned always on top' : 'Unpinned floating note');
    }

    private function applyBorderless(bool $enabled): void
    {
        if (! $this->isStickyAlive()) {
            $this->borderlessCheck->setChecked($this->borderless);
            $this->menuBorderless->setChecked($this->borderless);

            return;
        }
        $this->sticky->setBorderless($enabled);
        $actual = $this->sticky->borderless();
        $this->borderless = $actual;
        $this->borderlessCheck->setChecked($actual);
        $this->menuBorderless->setChecked($actual);
        $this->syncStickyView();
        $this->announceDeferred($actual ? 'Borderless chrome enabled' : 'Standard window frame restored');
    }

    private function applyShadow(bool $enabled): void
    {
        if (! $this->isStickyAlive()) {
            $this->shadowCheck->setChecked($this->shadow);
            $this->menuShadow->setChecked($this->shadow);

            return;
        }
        $this->sticky->setShadow($enabled);
        $actual = $this->sticky->shadow();
        $this->shadow = $actual;
        $this->shadowCheck->setChecked($actual);
        $this->menuShadow->setChecked($actual);
        $this->syncStickyView();
        $this->announceDeferred($actual ? 'Drop shadow enabled' : 'Drop shadow hidden');
    }

    private function applyTitlebar(bool $enabled): void
    {
        if (! $this->isStickyAlive()) {
            $this->titlebarCheck->setChecked($this->titlebarEnabled);
            $this->menuTitlebar->setChecked($this->titlebarEnabled);

            return;
        }
        $this->sticky->setTitlebar($enabled ? $this->stickyArea : null);
        $this->titlebarEnabled = $enabled;
        $this->titlebarCheck->setChecked($enabled);
        $this->menuTitlebar->setChecked($enabled);
        $this->syncStickyView();
        $this->announceDeferred($enabled ? 'Custom titlebar drag active' : 'Custom titlebar cleared (setTitlebar(null))');
    }

    private function applyProtectUnsaved(bool $enabled): void
    {
        $this->protectUnsaved = $enabled;
        $this->protectCheck->setChecked($enabled);
        $this->menuProtect->setChecked($enabled);
        $this->announceDeferred($enabled ? 'Close protection active' : 'Close protection disabled');
    }

    private function applyCornerStyle(WindowCornerStyle $style): void
    {
        if (! $this->isStickyAlive()) {
            return;
        }
        $this->sticky->setCornerStyle($style);
        $actual = $this->sticky->cornerStyle();
        $this->cornerStyle = $actual;
        $this->syncStickyView();
        $this->announceDeferred('Corner style: ' . $this->cornerStyleLabel($actual));
    }

    private function applySizePreset(string $name, int $width, int $height): void
    {
        if (! $this->isStickyAlive()) {
            return;
        }
        $this->sticky->setContentSize($width, $height);
        [$actualW, $actualH] = $this->sticky->contentSize();
        $this->syncStickyView();
        $this->announceDeferred("Resized to {$name} ({$actualW}×{$actualH})");
    }

    private function applyTheme(int $index): void
    {
        $this->themeIndex = $index;
        $themeName = self::THEMES[$index]['name'] ?? 'Custom';
        $this->syncStickyView();
        $this->announceDeferred("Theme: {$themeName}");
    }

    // --- Note, File & Clipboard Actions --------------------------------------

    private function resetNote(): void
    {
        $this->titleEntry->setText('Untitled Desk Note');
        $this->bodyEntry->setText('');
        $this->lastFilePath = null;
        $this->markDirty('Started a fresh note');
        $this->syncStickyView();
    }

    private function importNote(): void
    {
        $dialogs = Dialogs::for($this->manager);
        $path = $dialogs->openFile();
        if ($path === null) {
            return;
        }

        $contents = @file_get_contents($path);
        if ($contents === false) {
            $dialogs->error('Import Failed', "Could not read file:\n{$path}");

            return;
        }

        $this->lastFilePath = $path;
        $stem = pathinfo($path, PATHINFO_FILENAME);
        $this->titleEntry->setText($stem !== '' ? $stem : basename($path));
        $this->bodyEntry->setText($contents);
        $this->markSaved('Imported ' . basename($path));
        $this->syncStickyView();
    }

    private function exportNote(): void
    {
        $dialogs = Dialogs::for($this->manager);
        $path = $dialogs->saveFile();
        if ($path === null) {
            return;
        }

        $payload = $this->formattedNoteText();
        if (@file_put_contents($path, $payload) === false) {
            $dialogs->error('Export Failed', "Could not write file:\n{$path}");

            return;
        }

        $this->lastFilePath = $path;
        $this->markSaved('Exported ' . basename($path));
        $dialogs->msgBox('Note Exported', "Saved note to:\n{$path}");
    }

    private function copyNoteToClipboard(): void
    {
        $ok = Clipboard::copy($this->formattedNoteText());
        $this->announceDeferred($ok ? 'Copied note to clipboard' : 'Clipboard utility unavailable on this system');
    }

    private function pasteFromClipboard(): void
    {
        $clip = Clipboard::paste();
        if ($clip === null || trim($clip) === '') {
            $this->announceDeferred('Clipboard is empty or unavailable');

            return;
        }

        $current = $this->bodyEntry->text();
        $merged = $current === '' ? $clip : rtrim($current, "\n") . "\n\n" . $clip;
        $this->bodyEntry->setText($merged);
        $this->markDirty('Pasted from clipboard');
        $this->syncStickyView();
    }

    private function insertTimestamp(): void
    {
        $stamp = '[' . date('Y-m-d H:i:s') . '] ';
        $current = $this->bodyEntry->text();
        $this->bodyEntry->setText($current === '' ? $stamp : rtrim($current, "\n") . "\n" . $stamp);
        $this->markDirty('Inserted timestamp');
        $this->syncStickyView();
    }

    private function showPreferencesDialog(): void
    {
        $corner = $this->isStickyAlive() ? $this->cornerStyleLabel($this->sticky->cornerStyle()) : 'n/a';
        $size = $this->isStickyAlive() ? implode('×', $this->sticky->contentSize()) : 'closed';

        Dialogs::for($this->manager)->msgBox(
            'Floating Desk Notes — Preferences',
            implode("\n", [
                'Always on Top: ' . ($this->keepAbove ? 'On' : 'Off'),
                'Borderless Chrome: ' . ($this->borderless ? 'On' : 'Off'),
                'Drop Shadow: ' . ($this->shadow ? 'On' : 'Off'),
                'Custom Titlebar Drag: ' . ($this->titlebarEnabled ? 'On' : 'Off (null)'),
                "Corner Style: {$corner}",
                "Sticky Content Size: {$size}",
                'Protect Unsaved on Close: ' . ($this->protectUnsaved ? 'On' : 'Off'),
                'Last File: ' . ($this->lastFilePath ?? 'None'),
            ]),
        );
    }

    private function showAboutDialog(): void
    {
        Dialogs::for($this->manager)->msgBox(
            'About Floating Desk Notes',
            "Floating Desk Notes for PHP libui (v0.9.0 showcase)\n\n"
            . 'Demonstrates multi-window App::new() lifecycles, composed Window::onClosing() vetoes, '
            . 'custom borderless/pinned/rounded window chrome with live setTitlebar(?Control), '
            . 'Dialogs::for(), Clipboard::copy()/paste(), and Loop::repeat()/defer()/isRunning().',
        );
    }

    // --- State & View Sync ---------------------------------------------------

    private function markDirty(string $reason): void
    {
        $this->dirty = true;
        $this->secondsSinceEdit = 0;
        $this->announceDeferred($reason);
    }

    private function markSaved(string $reason): void
    {
        $this->dirty = false;
        $this->secondsSinceEdit = 0;
        $this->syncStickyView();
        $this->announceDeferred($reason);
    }

    private function announceDeferred(string $message): void
    {
        $this->lastNotice = $message;
        // Marshal status updates onto the next event-loop tick via Loop::defer().
        Loop::defer(function (): void {
            if ($this->managerClosed || $this->manager->isDestroyed()) {
                return;
            }
            $this->updateStatusLine();
        });
    }

    private function syncStickyView(): void
    {
        if ($this->stickyClosed || $this->sticky->isDestroyed()) {
            return;
        }

        $title = trim($this->titleEntry->text());
        $body = $this->bodyEntry->text();

        $this->sticky->setTitle($title !== '' ? $title : 'Floating Note');
        $this->canvasBarLabel = match (true) {
            ! $this->titlebarEnabled => 'Titlebar cleared (null)',
            $this->keepAbove => '⠿ Pinned Note · Drag bar',
            default => '⠿ Floating Note · Drag bar',
        };

        [$w, $h] = $this->sticky->contentSize();
        $this->cornerStyle = $this->sticky->cornerStyle();
        $badges = [];
        if ($this->sticky->keepAbove()) {
            $badges[] = 'Pinned';
        }
        if ($this->sticky->borderless()) {
            $badges[] = 'Borderless';
        }
        $badges[] = $this->cornerStyleLabel($this->cornerStyle);
        $badges[] = "{$w}×{$h}";
        $badges[] = $this->dirty ? 'Unsaved' : 'Saved';

        $this->canvasTitle = $title !== '' ? $title : 'Untitled Note';
        $this->canvasBody = $body;
        $this->canvasFooter = implode(' · ', $badges);
        $this->canvas->redraw();
    }

    private function updateStatusLine(): void
    {
        if ($this->managerClosed || $this->manager->isDestroyed()) {
            return;
        }

        $body = $this->bodyEntry->text();
        $words = $this->wordCount($body);
        $chars = mb_strlen($body);
        $pulse = ($this->pulseTicks % 2) === 0 ? '●' : '○';
        $loopState = Loop::isRunning() ? 'loop:on' : 'loop:idle';

        $savePulse = match (true) {
            ! $this->dirty => 'Saved',
            $this->secondsSinceEdit >= 10 => "Unsaved ({$this->secondsSinceEdit}s)",
            default => 'Unsaved (pulse ' . (10 - $this->secondsSinceEdit) . 's)',
        };

        $geometry = 'sticky:closed';
        if (! $this->stickyClosed && ! $this->sticky->isDestroyed()) {
            [$w, $h] = $this->sticky->contentSize();
            $geometry = "{$w}×{$h}";
        }

        $this->statusLabel->setText(
            "{$pulse} {$loopState}  ·  {$words}w / {$chars}c  ·  {$geometry}  ·  {$savePulse}  ·  {$this->lastNotice}",
        );
    }

    private function formattedNoteText(): string
    {
        $title = trim($this->titleEntry->text());
        $body = $this->bodyEntry->text();

        return $title === '' ? $body : "{$title}\n" . str_repeat('=', mb_strlen($title)) . "\n\n{$body}";
    }

    private function wordCount(string $text): int
    {
        $trimmed = trim($text);
        if ($trimmed === '') {
            return 0;
        }
        $parts = preg_split('/\s+/u', $trimmed, -1, PREG_SPLIT_NO_EMPTY);

        return $parts === false ? 0 : count($parts);
    }

    private function cornerStyleLabel(WindowCornerStyle $style): string
    {
        return match ($style) {
            WindowCornerStyle::None => 'Square',
            WindowCornerStyle::Rounded => 'Rounded',
            WindowCornerStyle::RoundedSmall => 'Rounded Small',
        };
    }

    private static function resolveSansFamily(): string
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
};

$deskNotes->run();
