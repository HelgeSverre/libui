<?php

declare(strict_types=1);

namespace Libui\Text;

use Libui\Ffi;
use Libui\Generated\Enum\TextItalic;
use Libui\Generated\Enum\TextStretch;
use Libui\Generated\Enum\TextWeight;

/**
 * The default font for a TextLayout, wrapping the uiFontDescriptor struct
 * {Family char*, Size double, Weight, Italic, Stretch}.
 *
 * The struct holds a raw char* into a C-allocated copy of the family name; both
 * the struct and that string buffer are retained on this object so libui's
 * pointers stay valid for as long as the descriptor is in use.
 */
final class FontDescriptor
{
    private \FFI\CData $descriptor;
    /** The C char[] backing the struct's Family pointer; kept alive past addr(). */
    private \FFI\CData $familyBuffer;

    public function __construct(
        string $family = 'Arial',
        float $size = 14.0,
        TextWeight $weight = TextWeight::Normal,
        TextItalic $italic = TextItalic::Normal,
        TextStretch $stretch = TextStretch::Normal,
    ) {
        self::assertFamily($family);
        self::assertSize($size);

        $ffi = Ffi::get();
        $descriptor = $ffi->new('uiFontDescriptor');

        // Allocate a NUL-terminated C copy of the family name and point at it.
        $bytes = \strlen($family);
        $buffer = $ffi->new('char[' . ($bytes + 1) . ']');
        \FFI::memcpy($buffer, $family, $bytes);
        $buffer[$bytes] = "\0";

        // addr($buffer[0]) yields a plain `char *` into the buffer (no cast needed).
        $descriptor->Family = \FFI::addr($buffer[0]);
        $descriptor->Size = $size;
        $descriptor->Weight = $weight->value;
        $descriptor->Italic = $italic->value;
        $descriptor->Stretch = $stretch->value;

        $this->descriptor = $descriptor;
        $this->familyBuffer = $buffer;
    }

    /** Deep-copy the underlying uiFontDescriptor and its family C buffer so clones do not alias CData. */
    public function __clone(): void
    {
        $family = $this->family();
        $size = $this->size();
        $weight = $this->weight();
        $italic = $this->italic();
        $stretch = $this->stretch();

        $this->descriptor = Ffi::get()->new('uiFontDescriptor');
        $this->setFamily($family);
        $this->setSize($size);
        $this->setWeight($weight);
        $this->setItalic($italic);
        $this->setStretch($stretch);
    }

    /**
     * Load the platform's default UI control font (wrapping uiLoadControlFont).
     *
     * Requires libui to be initialized ({@see Ffi::init()}).
     */
    public static function systemDefault(): self
    {
        Ffi::assertInitialized();
        $ffi = Ffi::get();
        $raw = $ffi->new('uiFontDescriptor');
        $ffi->uiLoadControlFont(\FFI::addr($raw));
        try {
            return self::fromCData($raw);
        } finally {
            $ffi->uiFreeFontDescriptor(\FFI::addr($raw));
        }
    }

    public function setFamily(string $family): self
    {
        self::assertFamily($family);

        $ffi = Ffi::get();
        $bytes = \strlen($family);
        $buffer = $ffi->new('char[' . ($bytes + 1) . ']');
        \FFI::memcpy($buffer, $family, $bytes);
        $buffer[$bytes] = "\0";

        $this->descriptor->Family = \FFI::addr($buffer[0]);
        $this->familyBuffer = $buffer;

        return $this;
    }

    public function setSize(float $size): self
    {
        self::assertSize($size);
        $this->descriptor->Size = $size;
        return $this;
    }

    public function setWeight(TextWeight $weight): self
    {
        $this->descriptor->Weight = $weight->value;
        return $this;
    }

    public function setItalic(TextItalic $italic): self
    {
        $this->descriptor->Italic = $italic->value;
        return $this;
    }

    public function setStretch(TextStretch $stretch): self
    {
        $this->descriptor->Stretch = $stretch->value;
        return $this;
    }

    /**
     * Build a FontDescriptor from an existing uiFontDescriptor struct (e.g. the one
     * FontButton fills). The family name is copied into a PHP-owned buffer, so the
     * source struct may be freed afterwards (libui's uiFreeFontButtonFont).
     */
    public static function fromCData(\FFI\CData $descriptor): self
    {
        $weight = (int) $descriptor->Weight;

        return new self(
            \FFI::string($descriptor->Family),
            $descriptor->Size,
            TextWeight::tryFrom($weight) ?? self::nearestWeight($weight),
            TextItalic::from($descriptor->Italic),
            TextStretch::from($descriptor->Stretch),
        );
    }

    private static function assertFamily(string $family): void
    {
        if (\str_contains($family, "\0") || \preg_match('//u', $family) !== 1) {
            throw new \InvalidArgumentException('Font family must be valid UTF-8 without NUL bytes.');
        }
    }

    private static function assertSize(float $size): void
    {
        if (! \is_finite($size) || $size <= 0.0) {
            throw new \InvalidArgumentException('Font size must be a finite positive number.');
        }
    }

    private static function nearestWeight(int $weight): TextWeight
    {
        $cases = TextWeight::cases();
        $nearest = $cases[0];
        $bestDistance = \abs($nearest->value - $weight);

        foreach ($cases as $case) {
            $distance = \abs($case->value - $weight);
            if ($distance < $bestDistance) {
                $nearest = $case;
                $bestDistance = $distance;
            }
        }

        return $nearest;
    }

    public function family(): string
    {
        return \FFI::string($this->descriptor->Family);
    }

    public function size(): float
    {
        return $this->descriptor->Size;
    }

    public function weight(): TextWeight
    {
        return TextWeight::from($this->descriptor->Weight);
    }

    public function italic(): TextItalic
    {
        return TextItalic::from($this->descriptor->Italic);
    }

    public function stretch(): TextStretch
    {
        return TextStretch::from($this->descriptor->Stretch);
    }

    /** @internal */
    public function toCData(): \FFI\CData
    {
        return \FFI::addr($this->descriptor);
    }
}
