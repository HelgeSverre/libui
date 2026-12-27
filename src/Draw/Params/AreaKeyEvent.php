<?php

declare(strict_types=1);

namespace Libui\Draw\Params;

use Libui\Generated\Enum\ExtKey;
use Libui\Generated\Flags\Modifiers;

/** A PHP view of uiAreaKeyEvent. */
final readonly class AreaKeyEvent
{
    public function __construct(
        public int $key, // ASCII code of the key, or 0 for an extended key
        public int $extKey, // see Generated\Enum\ExtKey
        public int $modifier, // a modifier pressed by itself (0 otherwise)
        public int $modifiers, // bitmask of modifiers held
        public bool $up, // true = key released, false = key pressed
    ) {}

    public static function fromCData(\FFI\CData $e): self
    {
        return new self(
            // C `char Key` binds to a one-char PHP string in FFI; (int) cast is always 0.
            $e->Key === '' ? 0 : \ord($e->Key),
            $e->ExtKey,
            $e->Modifier,
            $e->Modifiers,
            $e->Up !== 0,
        );
    }

    /** The pressed character, or '' for an extended (non-printable) key. */
    public function char(): string
    {
        return $this->key > 0 ? \chr($this->key) : '';
    }

    /** Whether the given modifier flag (see {@see Modifiers}) was held. */
    public function hasModifier(int $flag): bool
    {
        return Modifiers::has($this->modifiers, $flag);
    }

    /** The extended key enum case, or null if this event is not an extended key. */
    public function extKey(): ?ExtKey
    {
        return ExtKey::tryFrom($this->extKey);
    }
}
