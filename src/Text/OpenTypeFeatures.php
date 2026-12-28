<?php

declare(strict_types=1);

namespace Libui\Text;

use Libui\Ffi;
use Libui\Lifecycle;

/**
 * A bag of OpenType feature tags, wrapping uiOpenTypeFeatures*.
 *
 * Each entry maps a four-character feature tag (e.g. "liga", "smcp") to a
 * uint32 value. Hand the bag to {@see Attribute::features()};
 * libui clones the features into the attribute, so this wrapper keeps ownership
 * of its own uiOpenTypeFeatures and frees it on destruction.
 */
final class OpenTypeFeatures
{
    /** Native ownership cannot be duplicated by PHP object cloning. */
    private function __clone(): void {}

    private \FFI\CData $otf;

    private bool $freed = true;

    /**
     * Mirror of added tag => [tag, value] pairs (keyed with a ':' prefix so PHP
     * never coerces numeric 4-char tags like '1234' to int keys) so remove()
     * can avoid an upstream libui-ng bug (common/opentype.c) where
     * uiOpenTypeFeaturesRemove() swaps memmove's dest/src arguments when
     * removing a non-final sorted entry.
     *
     * @var array<string, array{string, int}>
     */
    private array $tags = [];

    public function __construct()
    {
        Ffi::assertInitialized();
        $this->otf = Ffi::get()->uiNewOpenTypeFeatures();
        $this->freed = false;
        Lifecycle::registerDrawingResource($this);
    }

    private static function assertTag(string $tag): void
    {
        if (\preg_match('/\A[\x20-\x7E]{4}\z/', $tag) !== 1) {
            throw new \InvalidArgumentException("OpenType feature tag must be exactly 4 printable ASCII characters, got: \"{$tag}\"");
        }
    }

    /**
     * Add (or overwrite) a feature. $tag must be exactly four characters.
     */
    public function add(string $tag, int $value): static
    {
        self::assertTag($tag);

        // PHP's FFI binds a C `char` parameter to a one-character PHP string,
        // not an int — pass the raw bytes.
        Ffi::get()->uiOpenTypeFeaturesAdd($this->handle(), $tag[0], $tag[1], $tag[2], $tag[3], $value);
        $this->tags[':' . $tag] = [$tag, $value];

        return $this;
    }

    /**
     * Remove a previously added feature. $tag must be exactly four characters.
     */
    public function remove(string $tag): static
    {
        self::assertTag($tag);
        $handle = $this->handle();
        $key = ':' . $tag;

        if (! \array_key_exists($key, $this->tags)) {
            Ffi::get()->uiOpenTypeFeaturesRemove($handle, $tag[0], $tag[1], $tag[2], $tag[3]);
            return $this;
        }

        unset($this->tags[$key]);

        // Upstream libui-ng common/opentype.c has swapped memmove(f + 1, f, ...)
        // when removing any entry other than the last sorted tag. Safe when no
        // remaining tag sorts after $tag; otherwise rebuild a fresh native bag.
        $hasLaterTag = array_any($this->tags, static fn (array $entry): bool => \strcmp($entry[0], $tag) > 0);

        if (! $hasLaterTag) {
            Ffi::get()->uiOpenTypeFeaturesRemove($handle, $tag[0], $tag[1], $tag[2], $tag[3]);
            return $this;
        }

        $ffi = Ffi::get();
        $replacement = $ffi->uiNewOpenTypeFeatures();
        foreach ($this->tags as [$remainingTag, $value]) {
            $ffi->uiOpenTypeFeaturesAdd($replacement, $remainingTag[0], $remainingTag[1], $remainingTag[2], $remainingTag[3], $value);
        }
        $ffi->uiFreeOpenTypeFeatures($this->otf);
        $this->otf = $replacement;

        return $this;
    }

    /**
     * Look up a feature's value, or null if the tag is not present.
     * $tag must be exactly four characters.
     */
    public function get(string $tag): ?int
    {
        self::assertTag($tag);

        $ffi = Ffi::get();
        $out = $ffi->new('uint32_t');
        // char params bind to one-character PHP strings (see add()).
        $present = $ffi->uiOpenTypeFeaturesGet($this->handle(), $tag[0], $tag[1], $tag[2], $tag[3], \FFI::addr($out));

        // @phpstan-ignore-next-line  scalar FFI\CData value access (uint32_t out-param)
        return $present !== 0 ? $out->cdata : null;
    }

    public function handle(): \FFI\CData
    {
        if ($this->freed) {
            throw new \LogicException('These native features have been freed.');
        }
        return $this->otf;
    }

    /**
     * Free the native features. Idempotent, and runs automatically on destruction.
     */
    public function free(): void
    {
        if ($this->freed) {
            return;
        }
        Ffi::get()->uiFreeOpenTypeFeatures($this->otf);
        $this->freed = true;
    }

    public function __destruct()
    {
        $this->free();
    }
}
