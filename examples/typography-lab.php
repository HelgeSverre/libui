<?php

declare(strict_types=1);

/**
 * Rich Typography & OpenType Studio — interactive specimen lab for libui's
 * Text, Style, OpenType, and declarative Build APIs.
 *
 * Showcases:
 * - FontDescriptor::systemDefault() and deep-cloned FontDescriptor variants
 * - Declarative layout with Build::window(), hbox(), vbox(), group(), tabs(),
 *   form(), and stretchy()
 * - TextStyle::with(), merge(), readonly $color/$background + RichText
 *   partial style inheritance over a base $defaultStyle
 * - Attribute::color(Color), background(Color), underline(),
 *   underlineColor(UnderlineColor::Custom, $color), and features()
 * - OpenTypeFeatures live add()/remove() toggles and get() inspection
 * - AttributedString live append(), insert(), delete(), and text() with UTF-8
 *   character/byte telemetry
 * - TextLayout live setWidth(), setFont(), setAlign(), align(), font(), and
 *   extents() drawn in an Area with margin guides, interactive wrap-width
 *   ruler, measured bounding box (strokeRoundedRect + drawText), and a
 *   dark/light specimen paper toggle.
 *
 * Usage:
 *   php examples/typography-lab.php
 */

require __DIR__ . '/../vendor/autoload.php';

use Libui\Area;
use Libui\AreaDelegate;
use Libui\Build;
use Libui\Button;
use Libui\Checkbox;
use Libui\Color;
use Libui\ColorButton;
use Libui\Combobox;
use Libui\Draw\DrawContext;
use Libui\Draw\Params\AreaDrawParams;
use Libui\Draw\Params\AreaMouseEvent;
use Libui\Draw\StrokeParams;
use Libui\Entry;
use Libui\Ffi;
use Libui\FontButton;
use Libui\Generated\Enum\DrawTextAlign;
use Libui\Generated\Enum\TextItalic;
use Libui\Generated\Enum\TextWeight;
use Libui\Generated\Enum\Underline;
use Libui\Generated\Enum\UnderlineColor;
use Libui\Label;
use Libui\RadioButtons;
use Libui\Slider;
use Libui\Spinbox;
use Libui\Text\Attribute;
use Libui\Text\AttributedString;
use Libui\Text\FontDescriptor;
use Libui\Text\OpenTypeFeatures;
use Libui\Text\RichText;
use Libui\Text\TextLayout;
use Libui\Text\TextStyle;

/**
 * Returns the light archival paper or dark studio slate color palette.
 *
 * @return array{
 *     desk: Color,
 *     paper: Color,
 *     paperShadow: Color,
 *     paperBorder: Color,
 *     guide: Color,
 *     rulerBg: Color,
 *     rulerBorder: Color,
 *     rulerTick: Color,
 *     rulerText: Color,
 *     wrapBar: Color,
 *     wrapGuide: Color,
 *     accent: Color,
 *     bboxStroke: Color,
 *     bboxFill: Color,
 *     pillBg: Color,
 *     pillBorder: Color,
 *     pillText: Color,
 *     pillActiveBg: Color,
 *     pillActiveBorder: Color,
 *     pillActiveText: Color,
 *     sectionTitle: Color,
 *     mutedText: Color,
 *     divider: Color,
 *     defaultInk: Color,
 *     defaultAccentInk: Color,
 *     defaultHighlight: Color,
 *     defaultUnderline: Color,
 * }
 */
function paperPalette(bool $dark): array
{
    if ($dark) {
        return [
            'desk' => Color::rgb(0x0B0E14),
            'paper' => Color::rgb(0x141923),
            'paperShadow' => Color::rgb(0x000000, 0.35),
            'paperBorder' => Color::rgb(0x273043),
            'guide' => Color::rgb(0x64748B, 0.24),
            'rulerBg' => Color::rgb(0x1A2130),
            'rulerBorder' => Color::rgb(0x2B354A),
            'rulerTick' => Color::rgb(0x6B7A94),
            'rulerText' => Color::rgb(0x94A3B8),
            'wrapBar' => Color::rgb(0x38BDF8, 0.16),
            'wrapGuide' => Color::rgb(0x38BDF8, 0.65),
            'accent' => Color::rgb(0x38BDF8),
            'bboxStroke' => Color::rgb(0x38BDF8, 0.90),
            'bboxFill' => Color::rgb(0x38BDF8, 0.06),
            'pillBg' => Color::rgb(0x1B2232),
            'pillBorder' => Color::rgb(0x2E3A52),
            'pillText' => Color::rgb(0x94A3B8),
            'pillActiveBg' => Color::rgb(0x0C4A6E),
            'pillActiveBorder' => Color::rgb(0x38BDF8),
            'pillActiveText' => Color::rgb(0xE0F2FE),
            'sectionTitle' => Color::rgb(0x94A3B8),
            'mutedText' => Color::rgb(0x8896AB),
            'divider' => Color::rgb(0x253045),
            'defaultInk' => Color::rgb(0xEDF2F7),
            'defaultAccentInk' => Color::rgb(0x7DD3FC),
            'defaultHighlight' => Color::rgb(0x1E3A5F),
            'defaultUnderline' => Color::rgb(0xF59E0B),
        ];
    }

    return [
        'desk' => Color::rgb(0xECEAE4),
        'paper' => Color::rgb(0xFCFBF8),
        'paperShadow' => Color::rgb(0x181C24, 0.08),
        'paperBorder' => Color::rgb(0xD8D3C8),
        'guide' => Color::rgb(0x94A3B8, 0.28),
        'rulerBg' => Color::rgb(0xF3F0E9),
        'rulerBorder' => Color::rgb(0xDDD7CB),
        'rulerTick' => Color::rgb(0x8B8478),
        'rulerText' => Color::rgb(0x5B564D),
        'wrapBar' => Color::rgb(0x2563EB, 0.14),
        'wrapGuide' => Color::rgb(0x2563EB, 0.55),
        'accent' => Color::rgb(0x2563EB),
        'bboxStroke' => Color::rgb(0x2563EB, 0.85),
        'bboxFill' => Color::rgb(0x2563EB, 0.04),
        'pillBg' => Color::rgb(0xF4F2EC),
        'pillBorder' => Color::rgb(0xD6D0C4),
        'pillText' => Color::rgb(0x64748B),
        'pillActiveBg' => Color::rgb(0xDBEAFE),
        'pillActiveBorder' => Color::rgb(0x3B82F6),
        'pillActiveText' => Color::rgb(0x1D4ED8),
        'sectionTitle' => Color::rgb(0x475569),
        'mutedText' => Color::rgb(0x64748B),
        'divider' => Color::rgb(0xE4DFD5),
        'defaultInk' => Color::rgb(0x181C24),
        'defaultAccentInk' => Color::rgb(0x1D4ED8),
        'defaultHighlight' => Color::rgb(0xFEF3C7),
        'defaultUnderline' => Color::rgb(0xD97706),
    ];
}

/** Formats a Color as uppercase #RRGGBB for inspector labels and swatches. */
function formatColorHex(?Color $color): string
{
    if ($color === null) {
        return 'unset';
    }

    return sprintf('#%06X', $color->toHex());
}

Ffi::init();

/**
 * Central state and managed native text objects for the Typography Studio.
 *
 * Keeps ownership order explicit: TextLayout always outlives its AttributedString
 * while live, and is always freed before the string is replaced or torn down.
 */
$studio = new class {
    /** @var array<string, string> Ordered OpenType feature tags and labels */
    public const array OPENTYPE_CATALOG = [
        'liga' => 'Standard ligatures (fi fl ffi ffl)',
        'tnum' => 'Tabular figures (0123456789)',
        'zero' => 'Slashed zero (00 / 2026)',
        'smcp' => 'Small capitals (Typography)',
        'onum' => 'Oldstyle figures (1984–2026)',
        'dlig' => 'Discretionary ligatures (st ct)',
    ];

    /** @var list<array{label: string, before: string, accent: string, after: string}> */
    public const array PRESETS = [
        [
            'label' => 'OpenType Showcase',
            'before' => 'Affluent typography — ',
            'accent' => 'fi fl ffi ffl',
            'after' => " & Small Caps.\nTabular figures: 0123456789 · Slashed 00:42:08 · Café naïve (1984–2026).",
        ],
        [
            'label' => 'Multilingual UTF-8',
            'before' => 'UTF-8 byte boundaries: ',
            'accent' => '«Ångström & Zürich»',
            'after' => ' — 日本語 · Ελληνικά · naïve résumé · 0123456789.',
        ],
        [
            'label' => 'Tabular Ledger',
            'before' => "Quarterly Ledger (001–004)\n",
            'accent' => 'Q1: 01,240.00  |  Q2: 09,880.50',
            'after' => "\nQ3: 10,005.25  |  Q4: 20,400.00 — fi/fl ratio 0.85",
        ],
        [
            'label' => 'Editorial Pull-Quote',
            'before' => '“Typography is ',
            'accent' => 'what language looks like',
            'after' => ".”\n— Ellen Lupton, Thinking with Type (2004–2026) · fi fl 0123",
        ],
    ];

    /** @var list<TextWeight> */
    public const array WEIGHTS = [
        TextWeight::Light,
        TextWeight::Normal,
        TextWeight::Medium,
        TextWeight::SemiBold,
        TextWeight::Bold,
        TextWeight::Heavy,
    ];

    /** @var list<TextItalic> */
    public const array ITALICS = [
        TextItalic::Normal,
        TextItalic::Oblique,
        TextItalic::Italic,
    ];

    /** @var list<Underline> */
    public const array UNDERLINES = [
        Underline::None,
        Underline::Single,
        Underline::Double,
        Underline::Suggestion,
    ];

    /** @var list<UnderlineColor> */
    public const array UNDERLINE_COLORS = [
        UnderlineColor::Custom,
        UnderlineColor::Spelling,
        UnderlineColor::Grammar,
        UnderlineColor::Auxiliary,
    ];

    /** @var list<DrawTextAlign> */
    public const array ALIGNS = [
        DrawTextAlign::Left,
        DrawTextAlign::Center,
        DrawTextAlign::Right,
    ];

    public FontDescriptor $systemFont;
    public FontDescriptor $baseFont;
    public FontDescriptor $specimenFont;
    public OpenTypeFeatures $features;
    public AttributedString $specimen;
    public TextLayout $layout;

    public bool $darkPaper = false;
    public float $fontSize = 20.0;
    public TextWeight $fontWeight = TextWeight::Normal;
    public TextItalic $fontItalic = TextItalic::Normal;
    public float $wrapWidth = 460.0;
    public DrawTextAlign $align = DrawTextAlign::Left;

    public Color $inkColor;
    public Color $accentColor;
    public Color $highlightColor;
    public Underline $underline = Underline::Single;
    public UnderlineColor $underlineColorMode = UnderlineColor::Custom;
    public Color $underlineColor;

    public int $presetIndex = 0;

    /** @var list<array{start: int, end: int}> UTF-8 byte spans styled with accent/highlight/underline */
    private array $accentRanges = [];

    public function __construct()
    {
        $palette = paperPalette(false);
        $this->inkColor = $palette['defaultInk'];
        $this->accentColor = $palette['defaultAccentInk'];
        $this->highlightColor = $palette['defaultHighlight'];
        $this->underlineColor = $palette['defaultUnderline'];

        // Start from the platform's default UI font, then clone it for derived variants.
        $this->systemFont = FontDescriptor::systemDefault();
        $this->baseFont = clone $this->systemFont;
        $this->specimenFont = $this->cloneSpecimenFont();

        $this->features = new OpenTypeFeatures();
        $this->features->add('liga', 1)->add('tnum', 1)->add('zero', 1);

        $this->specimen = new AttributedString();
        $this->layout = new TextLayout($this->specimen, $this->specimenFont, $this->wrapWidth, $this->align);
        $this->loadPreset(0);
    }

    /** Derive the active specimen FontDescriptor via safe clone without mutating $baseFont. */
    public function cloneSpecimenFont(): FontDescriptor
    {
        $derived = clone $this->baseFont;
        $derived->setSize($this->fontSize)->setWeight($this->fontWeight)->setItalic($this->fontItalic);

        return $derived;
    }

    /** Derive a crisp UI/caption FontDescriptor via safe clone from the platform default. */
    public function cloneUiFont(float $size, TextWeight $weight = TextWeight::Normal): FontDescriptor
    {
        $ui = clone $this->systemFont;
        $ui->setSize($size)->setWeight($weight)->setItalic(TextItalic::Normal);

        return $ui;
    }

    public function setBaseFont(FontDescriptor $font): void
    {
        $this->baseFont = clone $font;
        $this->fontSize = max(10.0, min(48.0, round($font->size())));
        $this->fontWeight = $font->weight();
        $this->fontItalic = $font->italic();
        $this->refreshSpecimenFont();
    }

    public function resetToSystemFont(): void
    {
        $this->systemFont = FontDescriptor::systemDefault();
        $this->baseFont = clone $this->systemFont;
        $this->fontSize = 20.0;
        $this->fontWeight = TextWeight::Normal;
        $this->fontItalic = TextItalic::Normal;
        $this->refreshSpecimenFont();
    }

    public function refreshSpecimenFont(): void
    {
        $this->specimenFont = $this->cloneSpecimenFont();
        $this->layout->setFont($this->specimenFont);
    }

    public function setWrapWidth(float $width): void
    {
        $this->wrapWidth = max(180.0, min(620.0, $width));
        $this->layout->setWidth($this->wrapWidth);
    }

    public function setAlign(DrawTextAlign $align): void
    {
        $this->align = $align;
        $this->layout->setAlign($align);
    }

    public function setDarkPaper(bool $dark): void
    {
        $previous = paperPalette($this->darkPaper);
        $this->darkPaper = $dark;
        $next = paperPalette($this->darkPaper);

        // Adapt default studio colors seamlessly when flipping light/dark paper,
        // while preserving any custom colors the user picked explicitly.
        if ($this->inkColor->toHex() === $previous['defaultInk']->toHex()) {
            $this->inkColor = $next['defaultInk'];
        }
        if ($this->accentColor->toHex() === $previous['defaultAccentInk']->toHex()) {
            $this->accentColor = $next['defaultAccentInk'];
        }
        if ($this->highlightColor->toHex() === $previous['defaultHighlight']->toHex()) {
            $this->highlightColor = $next['defaultHighlight'];
        }

        $this->reapplyAllAttributes();
    }

    public function setOpenTypeFeature(string $tag, bool $enabled): void
    {
        if ($enabled) {
            $this->features->add($tag, 1);
        } else {
            $this->features->remove($tag);
        }

        $this->reapplyAllAttributes();
    }

    /**
     * Apply a named OpenType preset using add() and remove().
     *
     * @param list<string> $enabledTags
     */
    public function applyOpenTypePreset(array $enabledTags): void
    {
        foreach (array_keys(self::OPENTYPE_CATALOG) as $tag) {
            if (in_array($tag, $enabledTags, true)) {
                $this->features->add($tag, 1);
            } else {
                $this->features->remove($tag);
            }
        }

        $this->reapplyAllAttributes();
    }

    /** Inspect active OpenType tags strictly by calling OpenTypeFeatures::get(). */
    public function openTypeReadout(): string
    {
        $parts = [];
        foreach (array_keys(self::OPENTYPE_CATALOG) as $tag) {
            $value = $this->features->get($tag);
            $parts[] = $value !== null ? "{$tag}={$value}" : "{$tag}=off";
        }

        return implode('  ', array_slice($parts, 0, 3)) . "\n" . implode('  ', array_slice($parts, 3));
    }

    /** Load a preset into a fresh AttributedString, freeing old native objects in safe order. */
    public function loadPreset(int $index): void
    {
        $this->presetIndex = array_key_exists($index, self::PRESETS) ? $index : 0;
        $preset = self::PRESETS[$this->presetIndex];

        $nextString = new AttributedString();
        $nextString->append($preset['before'], Attribute::color($this->inkColor), Attribute::features($this->features));

        $accentStart = $nextString->length();
        $nextString->append(
            $preset['accent'],
            Attribute::color($this->accentColor),
            Attribute::background($this->highlightColor),
            Attribute::underline($this->underline),
            $this->underlineColorAttribute(),
            Attribute::features($this->features),
        );
        $accentEnd = $nextString->length();

        $nextString->append($preset['after'], Attribute::color($this->inkColor), Attribute::features($this->features));

        $this->accentRanges = [['start' => $accentStart, 'end' => $accentEnd]];

        // Free the old TextLayout BEFORE freeing the old AttributedString it retains.
        $oldLayout = $this->layout;
        $oldString = $this->specimen;

        $this->specimen = $nextString;
        $this->layout = new TextLayout($this->specimen, $this->specimenFont, $this->wrapWidth, $this->align);

        $oldLayout->free();
        $oldString->free();
    }

    /** Append a freshly styled span to the live AttributedString. */
    public function appendStyledSpan(string $snippet): void
    {
        if ($snippet === '') {
            return;
        }

        $start = $this->specimen->length();
        $this->specimen->append(
            $snippet,
            Attribute::color($this->accentColor),
            Attribute::background($this->highlightColor),
            Attribute::underline($this->underline),
            $this->underlineColorAttribute(),
            Attribute::features($this->features),
        );
        $end = $this->specimen->length();

        $this->accentRanges[] = ['start' => $start, 'end' => $end];
        $this->rebuildLayout();
    }

    /** Insert unattributed UTF-8 text at byte offset 0 and sync styling. */
    public function insertAtStart(string $snippet): void
    {
        if ($snippet === '') {
            return;
        }

        $delta = strlen($snippet);
        $this->specimen->insert($snippet, 0);

        foreach ($this->accentRanges as $i => $range) {
            $this->accentRanges[$i] = [
                'start' => $range['start'] + $delta,
                'end' => $range['end'] + $delta,
            ];
        }

        $this->reapplyAllAttributes();
    }

    /** Insert UTF-8 text at a safe code-point boundary near the midpoint of the specimen. */
    public function insertAtMidpoint(string $snippet): void
    {
        if ($snippet === '') {
            return;
        }

        $plain = $this->specimen->text();
        $charCount = mb_strlen($plain, 'UTF-8');
        $targetChar = intdiv($charCount, 2);

        // Snap near a whitespace boundary when one is close so prose reads cleanly.
        $windowStart = max(0, $targetChar - 8);
        $windowSlice = mb_substr($plain, $windowStart, 16, 'UTF-8');
        $spacePos = mb_strpos($windowSlice, ' ', 0, 'UTF-8');
        if ($spacePos !== false) {
            $targetChar = $windowStart + $spacePos;
        }

        $byteOffset = strlen(mb_substr($plain, 0, $targetChar, 'UTF-8'));
        $delta = strlen($snippet);

        $this->specimen->insert($snippet, $byteOffset);

        foreach ($this->accentRanges as $i => $range) {
            if ($byteOffset <= $range['start']) {
                $this->accentRanges[$i] = [
                    'start' => $range['start'] + $delta,
                    'end' => $range['end'] + $delta,
                ];
            } elseif ($byteOffset < $range['end']) {
                $this->accentRanges[$i] = [
                    'start' => $range['start'],
                    'end' => $range['end'] + $delta,
                ];
            }
        }

        $this->reapplyAllAttributes();
    }

    /** Delete the trailing word or up to 8 UTF-8 code points safely at a character boundary. */
    public function deleteTail(): void
    {
        $plain = $this->specimen->text();
        $totalBytes = strlen($plain);
        if ($totalBytes === 0) {
            return;
        }

        $trimmed = rtrim($plain, " \t\n");
        $trimmedChars = mb_strlen($trimmed, 'UTF-8');
        if ($trimmedChars === 0) {
            $startByte = 0;
        } else {
            $lastSpace = mb_strrpos($trimmed, ' ', 0, 'UTF-8');
            $lastNewline = mb_strrpos($trimmed, "\n", 0, 'UTF-8');
            $cutChar = max($lastSpace === false ? -1 : $lastSpace, $lastNewline === false ? -1 : $lastNewline);

            if ($cutChar <= 0 || ($trimmedChars - $cutChar) > 16) {
                $cutChar = max(0, $trimmedChars - 8);
            }

            $startByte = strlen(mb_substr($trimmed, 0, $cutChar, 'UTF-8'));
        }

        $this->specimen->delete($startByte, $totalBytes);

        $updated = [];
        foreach ($this->accentRanges as $range) {
            if ($range['start'] >= $startByte) {
                continue;
            }
            $clampedEnd = min($range['end'], $startByte);
            if ($clampedEnd > $range['start']) {
                $updated[] = ['start' => $range['start'], 'end' => $clampedEnd];
            }
        }
        $this->accentRanges = $updated;

        $this->reapplyAllAttributes();
    }

    /** Re-apply active foreground, background, underline, and OpenType attributes to the live string. */
    public function reapplyAllAttributes(): void
    {
        $length = $this->specimen->length();
        if ($length > 0) {
            $this->specimen->setAttribute(Attribute::color($this->inkColor), 0, $length);
            $this->specimen->setAttribute(Attribute::underline(Underline::None), 0, $length);
            $this->specimen->setAttribute(Attribute::features($this->features), 0, $length);

            foreach ($this->accentRanges as $range) {
                $start = max(0, min($range['start'], $length));
                $end = max($start, min($range['end'], $length));
                if ($end <= $start) {
                    continue;
                }

                $this->specimen->setAttribute(Attribute::color($this->accentColor), $start, $end);
                $this->specimen->setAttribute(Attribute::background($this->highlightColor), $start, $end);
                $this->specimen->setAttribute(Attribute::underline($this->underline), $start, $end);
                $this->specimen->setAttribute($this->underlineColorAttribute(), $start, $end);
                $this->specimen->setAttribute(Attribute::features($this->features), $start, $end);
            }
        }

        $this->rebuildLayout();
    }

    /** Base TextStyle used for the RichText partial-inheritance showcase. */
    public function richTextDefaultStyle(): TextStyle
    {
        return new TextStyle(
            family: $this->specimenFont->family(),
            size: max(12.5, min(16.5, $this->fontSize * 0.72)),
            weight: TextWeight::Normal,
            italic: TextItalic::Normal,
            color: $this->inkColor,
        );
    }

    /**
     * Build a merged badge TextStyle via TextStyle::with() and TextStyle::merge()
     * so callers can inspect both $color and $background directly.
     */
    public function richTextMergedAccentStyle(TextStyle $base): TextStyle
    {
        $emphasis = new TextStyle(weight: TextWeight::Bold)->with(italic: TextItalic::Italic);
        $tint = new TextStyle(color: $this->accentColor, background: $this->highlightColor);

        return $base->merge($emphasis)->merge($tint);
    }

    /**
     * Build a multi-span RichText block demonstrating partial TextStyle inheritance:
     * changing only weight, italic, or underline preserves the base font family, size, and ink color.
     */
    public function buildRichTextShowcase(): RichText
    {
        $base = $this->richTextDefaultStyle();
        $boldOnly = new TextStyle(weight: TextWeight::Bold);
        $italicOnly = new TextStyle(italic: TextItalic::Italic);
        $underlineOnly = new TextStyle(underline: $this->underline === Underline::None ? Underline::Single : $this->underline);
        $mergedBadge = $this->richTextMergedAccentStyle($base);

        return RichText::create($base)
            ->append('Base prose inherits ')
            ->append('weight-only Bold', $boldOnly)
            ->append(', ')
            ->append('italic-only Italic', $italicOnly)
            ->append(', ')
            ->append('underline-only Underline', $underlineOnly)
            ->append(', and ')
            ->append(' with()+merge() highlight ', $mergedBadge)
            ->append(' — keeping base family, size, and color intact.');
    }

    /**
     * Compute UTF-8 character/byte stats directly from AttributedString::text() and length().
     *
     * @return array{chars: int, bytes: int, delta: int, words: int, lines: int}
     */
    public function utf8Stats(): array
    {
        $plain = $this->specimen->text();
        $bytes = $this->specimen->length();
        $chars = mb_strlen($plain, 'UTF-8');
        $trimmed = trim($plain);
        if ($trimmed === '') {
            $words = 0;
        } else {
            $parts = preg_split('/\s+/u', $trimmed, -1, \PREG_SPLIT_NO_EMPTY);
            $words = $parts === false ? 0 : count($parts);
        }
        $lines = $plain === '' ? 0 : substr_count($plain, "\n") + 1;

        return [
            'chars' => $chars,
            'bytes' => $bytes,
            'delta' => $bytes - $chars,
            'words' => $words,
            'lines' => $lines,
        ];
    }

    /** Concise proof that cloning $baseFont into $specimenFont never mutates $baseFont. */
    public function cloneProofSummary(): string
    {
        $base = sprintf('%s %.0fpt %s', $this->baseFont->family(), $this->baseFont->size(), $this->baseFont->weight()->name);
        $spec = sprintf(
            '%s %.0fpt %s %s',
            $this->specimenFont->family(),
            $this->specimenFont->size(),
            $this->specimenFont->weight()->name,
            $this->specimenFont->italic()->name,
        );

        return "Base:  {$base}\nClone: {$spec}";
    }

    public function free(): void
    {
        $this->layout->free();
        $this->specimen->free();
        $this->features->free();
    }

    private function underlineColorAttribute(): Attribute
    {
        return $this->underlineColorMode === UnderlineColor::Custom
            ? Attribute::underlineColor(UnderlineColor::Custom, $this->underlineColor)
            : Attribute::underlineColor($this->underlineColorMode);
    }

    private function rebuildLayout(): void
    {
        // Calling setWidth() triggers TextLayout::rebuild() on the live string.
        $this->layout->setWidth($this->wrapWidth);
    }
};

// ---------------------------------------------------------------------------
// Application bootstrap
// ---------------------------------------------------------------------------

// Labels and shared controls referenced across event callbacks.
$widthValueLabel = new Label(sprintf('%.0f pt', $studio->wrapWidth));
$cloneProofLabel = new Label($studio->cloneProofSummary());
$openTypeStatusLabel = new Label($studio->openTypeReadout());
$utf8StatsLabel = new Label('');
$styleSummaryLabel = new Label('');
$telemetryLabel = new Label('');

$widthSlider = new Slider(180, 620);
$widthSlider->setValue((int) $studio->wrapWidth);

/** @var Area|null $area */
$area = null;

$syncAll = static function () use ($studio, $widthValueLabel, $cloneProofLabel, $openTypeStatusLabel, $utf8StatsLabel, $styleSummaryLabel, $telemetryLabel, &$area): void {
    $widthValueLabel->setText(sprintf('%.0f pt', $studio->layout->width()));
    $cloneProofLabel->setText($studio->cloneProofSummary());
    $openTypeStatusLabel->setText("get():\n" . $studio->openTypeReadout());

    $stats = $studio->utf8Stats();
    $utf8StatsLabel->setText(sprintf(
        "Chars: %d | Bytes: %d (+%d UTF-8)\nWords: %d | Lines: %d",
        $stats['chars'],
        $stats['bytes'],
        $stats['delta'],
        $stats['words'],
        $stats['lines'],
    ));

    $baseStyle = $studio->richTextDefaultStyle();
    $mergedStyle = $studio->richTextMergedAccentStyle($baseStyle);
    $styleSummaryLabel->setText(sprintf(
        "Base color: %s\nMerged color: %s\nMerged background: %s",
        formatColorHex($baseStyle->color),
        formatColorHex($mergedStyle->color),
        formatColorHex($mergedStyle->background),
    ));

    [$extW, $extH] = $studio->layout->extents();
    $telemetryLabel->setText(sprintf(
        "Font: %s %.0fpt (%s)\nAlign: %s | Wrap: %.0f pt\nExtents: %.1f × %.1f pt | %d ch / %d B",
        $studio->layout->font()->family(),
        $studio->layout->font()->size(),
        $studio->layout->font()->weight()->name,
        $studio->layout->align()->name,
        $studio->layout->width(),
        $extW,
        $extH,
        $stats['chars'],
        $stats['bytes'],
    ));

    $area?->queueRedrawAll();
};

// Custom-drawn Area: archival specimen paper, calibrated wrap-width ruler,
// margin guides, measured bounding box, OpenType pill strip, and RichText card.
$canvasDelegate = new class($studio, static function (float $draggedWidth) use ($studio, $widthSlider, $syncAll): void {
    $studio->setWrapWidth($draggedWidth);
    $widthSlider->setValue((int) $draggedWidth);
    $syncAll();
}) extends AreaDelegate {
    private const float DESK_PAD = 18.0;
    private const float SHEET_MARGIN_X = 34.0;
    private const float RULER_TOP_OFFSET = 18.0;
    private const float RULER_HEIGHT = 28.0;

    private bool $draggingRuler = false;
    private float $lastTextOriginX = 52.0;
    private float $lastRulerTopY = 36.0;
    private float $lastRulerWidth = 460.0;

    /** @var callable(float): void */
    private $onWrapWidthDragged;

    /**
     * @param callable(float): void $onWrapWidthDragged
     */
    public function __construct(
        private readonly object $studio,
        callable $onWrapWidthDragged,
    ) {
        $this->onWrapWidthDragged = $onWrapWidthDragged;
    }

    public function draw(DrawContext $ctx, AreaDrawParams $p): void
    {
        $w = $p->areaWidth;
        $h = $p->areaHeight;
        if ($w < 60.0 || $h < 60.0) {
            return;
        }

        $palette = paperPalette($this->studio->darkPaper);

        // 1. Studio desk backdrop + paper sheet with soft elevation shadow.
        $ctx->fillRect(0.0, 0.0, $w, $h, $palette['desk']);

        $paperX = self::DESK_PAD;
        $paperY = self::DESK_PAD;
        $paperW = max(120.0, $w - (2.0 * self::DESK_PAD));
        $paperH = max(120.0, $h - (2.0 * self::DESK_PAD));

        $ctx->fillRoundedRect($paperX + 2.0, $paperY + 4.0, $paperW, $paperH, 12.0, $palette['paperShadow']);
        $ctx->fillRoundedRect($paperX, $paperY, $paperW, $paperH, 12.0, $palette['paper']);
        $ctx->strokeRoundedRect($paperX, $paperY, $paperW, $paperH, 12.0, $palette['paperBorder'], StrokeParams::solid(1.0));

        // 2. Crisp sheet margin guides (vertical & horizontal hairlines).
        $textX = $paperX + self::SHEET_MARGIN_X;
        $rightMarginX = $paperX + $paperW - self::SHEET_MARGIN_X;
        $usableW = max(120.0, $rightMarginX - $textX);
        $rulerY = $paperY + self::RULER_TOP_OFFSET;
        $footerY = $paperY + $paperH - 30.0;

        $this->lastTextOriginX = $textX;
        $this->lastRulerTopY = $rulerY;
        $this->lastRulerWidth = $usableW;

        $guideStroke = StrokeParams::solid(0.75);
        $ctx->drawLine($textX, $paperY + 8.0, $textX, $paperY + $paperH - 8.0, $palette['guide'], $guideStroke);
        $ctx->drawLine($rightMarginX, $paperY + 8.0, $rightMarginX, $paperY + $paperH - 8.0, $palette['guide'], $guideStroke);
        $ctx->drawLine($paperX + 10.0, $footerY - 6.0, $paperX + $paperW - 10.0, $footerY - 6.0, $palette['divider'], $guideStroke);

        // Derived UI fonts via safe clone of systemDefault() without mutating it.
        $microFont = $this->studio->cloneUiFont(10.0, TextWeight::Medium);
        $labelFont = $this->studio->cloneUiFont(11.0, TextWeight::SemiBold);
        $badgeFont = $this->studio->cloneUiFont(10.5, TextWeight::Medium);

        // 3. Calibrated wrap-width ruler along the top of the paper sheet.
        /** @var TextLayout $layout */
        $layout = $this->studio->layout;
        $effectiveWrap = min($layout->width(), $usableW);
        $this->drawRuler($ctx, $textX, $rulerY, $usableW, $effectiveWrap, $palette, $microFont);

        // 4. Band 1 — Live AttributedString + TextLayout Specimen.
        $band1HeaderY = $rulerY + self::RULER_HEIGHT + 14.0;
        $layoutFont = $layout->font();
        $layoutAlign = $layout->align();

        // Short tick from ruler handle down toward Band 1 (stops above header text).
        $wrapLineX = $textX + $effectiveWrap;
        $dashedGuide = StrokeParams::solid(1.0)->withDashed([4.0, 4.0]);
        $ctx->drawLine($wrapLineX, $rulerY + self::RULER_HEIGHT, $wrapLineX, $band1HeaderY - 4.0, $palette['wrapGuide'], $dashedGuide);

        $ctx->drawString('SPECIMEN · ATTRIBUTEDSTRING + OPENTYPE', $labelFont, $palette['sectionTitle'], $textX, $band1HeaderY);
        $alignBadge = sprintf(
            '%s · %s %.0fpt · Wrap %.0fpt',
            $layoutAlign->name,
            $layoutFont->family(),
            $layoutFont->size(),
            $layout->width(),
        );
        $ctx->drawString($alignBadge, $microFont, $palette['mutedText'], $textX, $band1HeaderY, $usableW, DrawTextAlign::Right);

        $specimenY = $band1HeaderY + 24.0;
        [$measuredW, $measuredH] = $layout->extents();
        $boxW = max(12.0, min($measuredW, $effectiveWrap));
        $boxH = max(18.0, $measuredH);

        // Vertical dashed wrap-width guide strictly framing the specimen band
        // so it never slices through OpenType pills or RichText headers below.
        $ctx->drawLine($wrapLineX, $specimenY - 6.0, $wrapLineX, $specimenY + $boxH + 6.0, $palette['wrapGuide'], $dashedGuide);

        // Compute tight bounding-box X for Left, Center, or Right alignment.
        $boxX = match ($layoutAlign) {
            DrawTextAlign::Left => $textX,
            DrawTextAlign::Center => $textX + max(0.0, ($layout->width() - $measuredW) / 2.0),
            DrawTextAlign::Right => $textX + max(0.0, $layout->width() - $measuredW),
        };
        $boxX = max($textX, min($boxX, $textX + $usableW - $boxW));

        // Faint wrap-width reference frame + crisp measured bounding box via strokeRoundedRect().
        $ctx->strokeRoundedRect(
            $textX - 4.0,
            $specimenY - 4.0,
            $effectiveWrap + 8.0,
            $boxH + 8.0,
            6.0,
            $palette['guide'],
            StrokeParams::solid(0.85)->withDashed([3.0, 3.0]),
        );
        $ctx->fillRoundedRect($boxX - 4.0, $specimenY - 4.0, $boxW + 8.0, $boxH + 8.0, 6.0, $palette['bboxFill']);
        $ctx->strokeRoundedRect($boxX - 4.0, $specimenY - 4.0, $boxW + 8.0, $boxH + 8.0, 6.0, $palette['bboxStroke'], StrokeParams::solid(1.35));

        // Draw the live TextLayout via DrawContext::drawText().
        $ctx->drawText($layout, $textX, $specimenY);

        // Dimension callout + OpenType feature pill strip underneath the specimen.
        // Right-align the pills on the same row when the paper is wide enough so
        // wider Linux/GTK fonts never collide with the Extents readout; otherwise
        // stack the pills cleanly on the next row.
        $pillsY = $specimenY + $boxH + 14.0;
        $dimText = sprintf('Extents: %.1f × %.1f pt', $measuredW, $measuredH);
        $ctx->drawString($dimText, $microFont, $palette['accent'], $textX, $pillsY + 3.0);

        $pillCount = count($this->studio::OPENTYPE_CATALOG);
        $pillsTotalW = ($pillCount * 58.0) + (max(0, $pillCount - 1) * 6.0);
        if (($usableW - $pillsTotalW) >= 190.0) {
            $this->drawOpenTypePills($ctx, $textX + $usableW - $pillsTotalW, $pillsY, $pillsTotalW, $palette, $badgeFont);
            $dividerY = $pillsY + 34.0;
        } else {
            $this->drawOpenTypePills($ctx, $textX, $pillsY + 24.0, $usableW, $palette, $badgeFont);
            $dividerY = $pillsY + 56.0;
        }

        // 5. Band 2 — RichText partial TextStyle inheritance panel.
        if (($dividerY + 86.0) < $footerY) {
            $ctx->drawLine($textX, $dividerY, $rightMarginX, $dividerY, $palette['divider'], StrokeParams::solid(1.0));
            $this->drawRichTextPanel($ctx, $textX, $dividerY + 14.0, $usableW, $footerY - $dividerY - 24.0, $palette, $labelFont, $microFont);
        }

        // 6. Paper footer strip: clone proof + live UTF-8 telemetry.
        $stats = $this->studio->utf8Stats();
        $sysFamily = $this->studio->systemFont->family();
        $specFamily = $this->studio->specimenFont->family();
        $footerLeft = $sysFamily === $specFamily
            ? sprintf(
                'systemDefault %.0fpt → clone %s %.0fpt %s',
                $this->studio->systemFont->size(),
                $specFamily,
                $this->studio->specimenFont->size(),
                $this->studio->specimenFont->weight()->name,
            )
            : sprintf(
                'default %.0fpt → clone %s %.0fpt %s',
                $this->studio->systemFont->size(),
                $specFamily,
                $this->studio->specimenFont->size(),
                $this->studio->specimenFont->weight()->name,
            );
        $footerRight = sprintf('%d chars · %d B (+%d UTF-8)', $stats['chars'], $stats['bytes'], $stats['delta']);

        $ctx->drawString($footerLeft, $microFont, $palette['mutedText'], $textX, $footerY + 2.0);
        $ctx->drawString($footerRight, $microFont, $palette['mutedText'], $textX, $footerY + 2.0, $usableW, DrawTextAlign::Right);
    }

    public function mouse(AreaMouseEvent $event): void
    {
        $inRulerBand = $event->y >= ($this->lastRulerTopY - 6.0) && $event->y <= ($this->lastRulerTopY + self::RULER_HEIGHT + 10.0);

        if ($event->down === 1 && $inRulerBand) {
            $this->draggingRuler = true;
            $this->applyDraggedWrapWidth($event->x);
        } elseif ($this->draggingRuler && $event->held !== 0) {
            $this->applyDraggedWrapWidth($event->x);
        } elseif ($event->up === 1) {
            $this->draggingRuler = false;
        }
    }

    public function dragBroken(): void
    {
        $this->draggingRuler = false;
    }

    private function applyDraggedWrapWidth(float $mouseX): void
    {
        $rawWidth = $mouseX - $this->lastTextOriginX;
        $clamped = max(180.0, min(620.0, min($rawWidth, max(180.0, $this->lastRulerWidth))));
        ($this->onWrapWidthDragged)(round($clamped));
    }

    /**
     * @param array<string, Color> $palette
     */
    private function drawRuler(
        DrawContext $ctx,
        float $x,
        float $y,
        float $width,
        float $wrapWidth,
        array $palette,
        FontDescriptor $tickFont,
    ): void {
        $h = self::RULER_HEIGHT;
        $ctx->fillRoundedRect($x, $y, $width, $h, 5.0, $palette['rulerBg']);
        $ctx->fillRoundedRect($x, $y, min($wrapWidth, $width), $h, 5.0, $palette['wrapBar']);
        $ctx->strokeRoundedRect($x, $y, $width, $h, 5.0, $palette['rulerBorder'], StrokeParams::solid(1.0));

        $tickStroke = StrokeParams::solid(0.85);
        for ($pt = 0; $pt <= (int) floor($width); $pt += 10) {
            $tx = $x + $pt;
            if (($pt % 100) === 0) {
                $ctx->drawLine($tx, $y + $h - 11.0, $tx, $y + $h, $palette['rulerTick'], $tickStroke);
                if (($pt + 28) <= $width) {
                    $ctx->drawString((string) $pt, $tickFont, $palette['rulerText'], $tx + 3.0, $y + 3.0);
                }
            } elseif (($pt % 50) === 0) {
                $ctx->drawLine($tx, $y + $h - 8.0, $tx, $y + $h, $palette['rulerTick'], $tickStroke);
            } else {
                $ctx->drawLine($tx, $y + $h - 4.0, $tx, $y + $h, $palette['guide'], $tickStroke);
            }
        }

        // Active wrap-width handle marker along the ruler.
        $markerX = $x + min($wrapWidth, $width);
        $ctx->fillRoundedRect($markerX - 3.0, $y + 2.0, 6.0, $h - 4.0, 3.0, $palette['accent']);
    }

    /**
     * @param array<string, Color> $palette
     */
    private function drawOpenTypePills(
        DrawContext $ctx,
        float $x,
        float $y,
        float $availableWidth,
        array $palette,
        FontDescriptor $pillFont,
    ): void {
        $cursorX = $x;
        $pillW = 58.0;
        $pillH = 20.0;
        $gap = 6.0;

        foreach (array_keys($this->studio::OPENTYPE_CATALOG) as $tag) {
            if (($cursorX + $pillW) > ($x + $availableWidth)) {
                break;
            }

            // Read back state strictly via OpenTypeFeatures::get().
            $active = $this->studio->features->get($tag) !== null;
            $bg = $active ? $palette['pillActiveBg'] : $palette['pillBg'];
            $border = $active ? $palette['pillActiveBorder'] : $palette['pillBorder'];
            $fg = $active ? $palette['pillActiveText'] : $palette['pillText'];

            $ctx->fillRoundedRect($cursorX, $y, $pillW, $pillH, 10.0, $bg);
            $ctx->strokeRoundedRect($cursorX, $y, $pillW, $pillH, 10.0, $border, StrokeParams::solid(1.0));
            $ctx->drawString($active ? "{$tag} ●" : $tag, $pillFont, $fg, $cursorX, $y + 3.0, $pillW, DrawTextAlign::Center);

            $cursorX += $pillW + $gap;
        }
    }

    /**
     * @param array<string, Color> $palette
     */
    private function drawRichTextPanel(
        DrawContext $ctx,
        float $x,
        float $y,
        float $width,
        float $maxHeight,
        array $palette,
        FontDescriptor $labelFont,
        FontDescriptor $microFont,
    ): void {
        $baseStyle = $this->studio->richTextDefaultStyle();
        $mergedStyle = $this->studio->richTextMergedAccentStyle($baseStyle);

        // Read resolved Color objects directly via TextStyle::$color and $background.
        $baseInk = $baseStyle->color ?? $palette['defaultInk'];
        $mergedInk = $mergedStyle->color ?? $palette['defaultAccentInk'];
        $mergedBg = $mergedStyle->background ?? $palette['defaultHighlight'];

        $ctx->drawString('RICHTEXT · PARTIAL STYLE INHERITANCE', $labelFont, $palette['sectionTitle'], $x, $y);

        // Swatch indicators for TextStyle::$color and $background on the right of the header.
        $swatchSummary = sprintf(
            'color %s   bg %s',
            formatColorHex($mergedInk),
            formatColorHex($mergedBg),
        );
        $ctx->drawString($swatchSummary, $microFont, $palette['mutedText'], $x, $y, $width - 42.0, DrawTextAlign::Right);
        $ctx->fillCircle($x + $width - 26.0, $y + 7.0, 5.5, $mergedInk);
        $ctx->strokeCircle($x + $width - 26.0, $y + 7.0, 5.5, $palette['paperBorder'], StrokeParams::solid(1.0));
        $ctx->fillCircle($x + $width - 10.0, $y + 7.0, 5.5, $mergedBg);
        $ctx->strokeCircle($x + $width - 10.0, $y + 7.0, 5.5, $palette['paperBorder'], StrokeParams::solid(1.0));

        $cardY = $y + 22.0;
        $richText = $this->studio->buildRichTextShowcase();
        $richLayout = null;
        try {
            $innerW = max(100.0, min($this->studio->layout->width(), $width) - 24.0);
            $richLayout = $richText->layout($innerW, $this->studio->layout->align());
            [, $richH] = $richLayout->extents();
            $cardH = min(max(44.0, $richH + 22.0), max(44.0, $maxHeight - 24.0));

            $ctx->fillRoundedRect($x, $cardY, $width, $cardH, 8.0, $palette['rulerBg']);
            $ctx->strokeRoundedRect($x, $cardY, $width, $cardH, 8.0, $palette['rulerBorder'], StrokeParams::solid(1.0));
            $ctx->drawText($richLayout, $x + 12.0, $cardY + 11.0);

            // Subtle base ink swatch dot on the bottom-right corner of the RichText card.
            $ctx->fillCircle($x + $width - 12.0, $cardY + $cardH - 12.0, 4.0, $baseInk);
        } finally {
            $richLayout?->free();
            $richText->string()->free();
        }
    }
};

$area = new Area($canvasDelegate);

// ---------------------------------------------------------------------------
// Tab 1: Type & Layout controls
// ---------------------------------------------------------------------------

$fontButton = new FontButton();
$sizeSpinbox = new Spinbox(10, 48);
$sizeSpinbox->setValue((int) $studio->fontSize);

$weightCombo = new Combobox();
foreach ($studio::WEIGHTS as $weight) {
    $weightCombo->append($weight->name);
}
$weightCombo->setSelected(1); // Normal

$italicCombo = new Combobox();
foreach ($studio::ITALICS as $italic) {
    $italicCombo->append($italic->name);
}
$italicCombo->setSelected(0); // Normal

$syncFontWidgets = static function () use ($studio, $sizeSpinbox, $weightCombo, $italicCombo): void {
    $sizeSpinbox->setValue((int) round($studio->fontSize));
    $weightIndex = array_search($studio->fontWeight, $studio::WEIGHTS, true);
    $weightCombo->setSelected($weightIndex === false ? 1 : $weightIndex);
    $italicIndex = array_search($studio->fontItalic, $studio::ITALICS, true);
    $italicCombo->setSelected($italicIndex === false ? 0 : $italicIndex);
};

$fontButton->onChanged(static function () use ($fontButton, $studio, $syncFontWidgets, $syncAll): void {
    $studio->setBaseFont($fontButton->font());
    $syncFontWidgets();
    $syncAll();
});

$resetSystemFontBtn = new Button('System Default');
$resetSystemFontBtn->onClicked(static function () use ($studio, $syncFontWidgets, $syncAll): void {
    $studio->resetToSystemFont();
    $syncFontWidgets();
    $syncAll();
});

$sizeSpinbox->onChanged(static function () use ($sizeSpinbox, $studio, $syncAll): void {
    $studio->fontSize = (float) $sizeSpinbox->value();
    $studio->refreshSpecimenFont();
    $syncAll();
});

$weightCombo->onSelected(static function () use ($weightCombo, $studio, $syncAll): void {
    $weight = $studio::WEIGHTS[$weightCombo->selected()] ?? null;
    if ($weight !== null) {
        $studio->fontWeight = $weight;
        $studio->refreshSpecimenFont();
        $syncAll();
    }
});

$italicCombo->onSelected(static function () use ($italicCombo, $studio, $syncAll): void {
    $italic = $studio::ITALICS[$italicCombo->selected()] ?? null;
    if ($italic !== null) {
        $studio->fontItalic = $italic;
        $studio->refreshSpecimenFont();
        $syncAll();
    }
});

$widthSlider->onChanged(static function () use ($widthSlider, $studio, $syncAll): void {
    $studio->setWrapWidth((float) $widthSlider->value());
    $syncAll();
});

$alignRadios = new RadioButtons();
foreach ($studio::ALIGNS as $align) {
    $alignRadios->append($align->name);
}
$alignRadios->setSelected(0);
$alignRadios->onSelected(static function () use ($alignRadios, $studio, $syncAll): void {
    $align = $studio::ALIGNS[$alignRadios->selected()] ?? null;
    if ($align !== null) {
        $studio->setAlign($align);
        $syncAll();
    }
});

$inkColorButton = new ColorButton();
$inkColorButton->setColor($studio->inkColor);

$accentColorButton = new ColorButton();
$accentColorButton->setColor($studio->accentColor);

$highlightColorButton = new ColorButton();
$highlightColorButton->setColor($studio->highlightColor);

$underlineColorButton = new ColorButton();
$underlineColorButton->setColor($studio->underlineColor);

$darkPaperCheck = new Checkbox('Dark studio paper');
$darkPaperCheck->setChecked($studio->darkPaper);
$darkPaperCheck->onToggled(static function () use ($darkPaperCheck, $studio, $inkColorButton, $accentColorButton, $highlightColorButton, $syncAll): void {
    $studio->setDarkPaper($darkPaperCheck->checked());
    $inkColorButton->setColor($studio->inkColor);
    $accentColorButton->setColor($studio->accentColor);
    $highlightColorButton->setColor($studio->highlightColor);
    $syncAll();
});

$typeAndLayoutTab = Build::vbox(
    Build::group(
        'Font & Safe Clone Variants',
        Build::vbox(
            Build::form([
                'Face' => Build::hbox(Build::stretchy($fontButton), $resetSystemFontBtn),
                'Size (pt)' => $sizeSpinbox,
                'Weight' => $weightCombo,
                'Italic' => $italicCombo,
            ]),
            $cloneProofLabel,
        ),
    ),
    Build::group(
        'TextLayout & Paper Surface',
        Build::form([
            'Wrap Width' => Build::hbox(Build::stretchy($widthSlider), $widthValueLabel),
            'Alignment' => $alignRadios,
            'Surface' => $darkPaperCheck,
        ]),
    ),
);

// ---------------------------------------------------------------------------
// Tab 2: OpenType & Style controls
// ---------------------------------------------------------------------------

/** @var array<string, Checkbox> $otfCheckboxes */
$otfCheckboxes = [];
$otfCheckboxList = [];

foreach ($studio::OPENTYPE_CATALOG as $tag => $description) {
    $cb = new Checkbox("{$tag} — {$description}");
    $cb->setChecked($studio->features->get($tag) !== null);
    $cb->onToggled(static function () use ($cb, $tag, $studio, $syncAll): void {
        $studio->setOpenTypeFeature($tag, $cb->checked());
        $syncAll();
    });
    $otfCheckboxes[$tag] = $cb;
    $otfCheckboxList[] = $cb;
}

$syncOtfCheckboxes = static function () use ($otfCheckboxes, $studio): void {
    foreach ($otfCheckboxes as $tag => $cb) {
        $cb->setChecked($studio->features->get($tag) !== null);
    }
};

$editorialOtfBtn = new Button('Editorial');
$editorialOtfBtn->onClicked(static function () use ($studio, $syncOtfCheckboxes, $syncAll): void {
    $studio->applyOpenTypePreset(['liga', 'onum', 'dlig']);
    $syncOtfCheckboxes();
    $syncAll();
});

$tabularOtfBtn = new Button('Tabular');
$tabularOtfBtn->onClicked(static function () use ($studio, $syncOtfCheckboxes, $syncAll): void {
    $studio->applyOpenTypePreset(['liga', 'tnum', 'zero']);
    $syncOtfCheckboxes();
    $syncAll();
});

$smallCapsOtfBtn = new Button('Small Caps');
$smallCapsOtfBtn->onClicked(static function () use ($studio, $syncOtfCheckboxes, $syncAll): void {
    $studio->applyOpenTypePreset(['liga', 'smcp', 'onum']);
    $syncOtfCheckboxes();
    $syncAll();
});

$clearOtfBtn = new Button('Clear All');
$clearOtfBtn->onClicked(static function () use ($studio, $syncOtfCheckboxes, $syncAll): void {
    $studio->applyOpenTypePreset([]);
    $syncOtfCheckboxes();
    $syncAll();
});

$inkColorButton->onChanged(static function () use ($inkColorButton, $studio, $syncAll): void {
    $studio->inkColor = $inkColorButton->color();
    $studio->reapplyAllAttributes();
    $syncAll();
});

$accentColorButton->onChanged(static function () use ($accentColorButton, $studio, $syncAll): void {
    $studio->accentColor = $accentColorButton->color();
    $studio->reapplyAllAttributes();
    $syncAll();
});

$highlightColorButton->onChanged(static function () use ($highlightColorButton, $studio, $syncAll): void {
    $studio->highlightColor = $highlightColorButton->color();
    $studio->reapplyAllAttributes();
    $syncAll();
});

$underlineCombo = new Combobox();
foreach ($studio::UNDERLINES as $u) {
    $underlineCombo->append($u->name);
}
$underlineCombo->setSelected(1); // Single
$underlineCombo->onSelected(static function () use ($underlineCombo, $studio, $syncAll): void {
    $underline = $studio::UNDERLINES[$underlineCombo->selected()] ?? null;
    if ($underline !== null) {
        $studio->underline = $underline;
        $studio->reapplyAllAttributes();
        $syncAll();
    }
});

$underlineToneCombo = new Combobox();
foreach ($studio::UNDERLINE_COLORS as $uc) {
    $underlineToneCombo->append($uc->name);
}
$underlineToneCombo->setSelected(0); // Custom
$underlineToneCombo->onSelected(static function () use ($underlineToneCombo, $studio, $syncAll): void {
    $tone = $studio::UNDERLINE_COLORS[$underlineToneCombo->selected()] ?? null;
    if ($tone !== null) {
        $studio->underlineColorMode = $tone;
        $studio->reapplyAllAttributes();
        $syncAll();
    }
});

$underlineColorButton->onChanged(static function () use ($underlineColorButton, $underlineToneCombo, $studio, $syncAll): void {
    $studio->underlineColor = $underlineColorButton->color();
    $studio->underlineColorMode = UnderlineColor::Custom;
    $underlineToneCombo->setSelected(0);
    $studio->reapplyAllAttributes();
    $syncAll();
});

$openTypeAndStyleTab = Build::vbox(
    Build::group(
        'OpenTypeFeatures (add / remove / get)',
        Build::vbox(
            Build::vbox(...$otfCheckboxList),
            Build::hbox(
                Build::stretchy($editorialOtfBtn),
                Build::stretchy($tabularOtfBtn),
            ),
            Build::hbox(
                Build::stretchy($smallCapsOtfBtn),
                Build::stretchy($clearOtfBtn),
            ),
            $openTypeStatusLabel,
        ),
    ),
    Build::group(
        'Color & Underline Attributes',
        Build::form([
            'Base Ink' => $inkColorButton,
            'Accent Ink' => $accentColorButton,
            'Highlight' => $highlightColorButton,
            'Underline' => $underlineCombo,
            'UL Color' => Build::hbox(Build::stretchy($underlineToneCombo), $underlineColorButton),
        ]),
    ),
);

// ---------------------------------------------------------------------------
// Tab 3: AttributedString Specimen & RichText Inspector
// ---------------------------------------------------------------------------

$presetCombo = new Combobox();
foreach ($studio::PRESETS as $preset) {
    $presetCombo->append($preset['label']);
}
$presetCombo->setSelected(0);
$presetCombo->onSelected(static function () use ($presetCombo, $studio, $syncAll): void {
    $selected = $presetCombo->selected();
    if ($selected >= 0) {
        $studio->loadPreset($selected);
        $syncAll();
    }
});

$snippetEntry = new Entry();
$snippetEntry->setText(' — «fi fl 0123»');

$appendStyledBtn = new Button('Append Styled');
$appendStyledBtn->onClicked(static function () use ($snippetEntry, $studio, $syncAll): void {
    $studio->appendStyledSpan($snippetEntry->text());
    $syncAll();
});

$insertStartBtn = new Button('Insert at Start');
$insertStartBtn->onClicked(static function () use ($snippetEntry, $studio, $syncAll): void {
    $studio->insertAtStart($snippetEntry->text());
    $syncAll();
});

$insertMidBtn = new Button('Insert at Mid');
$insertMidBtn->onClicked(static function () use ($snippetEntry, $studio, $syncAll): void {
    $studio->insertAtMidpoint($snippetEntry->text());
    $syncAll();
});

$deleteTailBtn = new Button('Delete Tail');
$deleteTailBtn->onClicked(static function () use ($studio, $syncAll): void {
    $studio->deleteTail();
    $syncAll();
});

$resetSpecimenBtn = new Button('Reset Specimen');
$resetSpecimenBtn->onClicked(static function () use ($studio, $syncAll): void {
    $studio->loadPreset($studio->presetIndex);
    $syncAll();
});

$specimenTab = Build::vbox(
    Build::group(
        'AttributedString Live Editing',
        Build::vbox(
            Build::form([
                'Preset' => $presetCombo,
                'Snippet' => $snippetEntry,
            ]),
            Build::hbox(Build::stretchy($appendStyledBtn), Build::stretchy($insertStartBtn)),
            Build::hbox(Build::stretchy($insertMidBtn), Build::stretchy($deleteTailBtn)),
            $resetSpecimenBtn,
            $utf8StatsLabel,
        ),
    ),
    Build::group(
        'TextStyle Color Inspection',
        Build::vbox(
            $styleSummaryLabel,
            new Label("RichText spans inherit base family,\nsize, and ink color unless overridden."),
        ),
    ),
);

// ---------------------------------------------------------------------------
// Root declarative layout via Build::*
// ---------------------------------------------------------------------------

$sidebar = Build::vbox(
    Build::stretchy(Build::tabs([
        'Type & Layout' => $typeAndLayoutTab,
        'OpenType' => $openTypeAndStyleTab,
        'Specimen' => $specimenTab,
    ])),
    Build::group('Live Layout Telemetry', $telemetryLabel),
);

$root = Build::hbox(
    $sidebar,
    Build::stretchy(Build::vbox(Build::stretchy($area))),
);

$syncAll();

$window = Build::window('Rich Typography & OpenType Studio', 1180, 740, $root);
$window->run($studio->free(...));
