<?php

declare(strict_types=1);

namespace Libui\Utils;

/**
 * Minimal cross-platform clipboard access.
 *
 * libui has no clipboard API, so this shells out to the platform's native tool.
 * On Linux it tries Wayland then X11 utilities in turn, so it works across
 * common setups (it's a no-op returning false if none are installed):
 *
 *   macOS    pbcopy / pbpaste
 *   Windows  clip / powershell Get-Clipboard -Raw
 *   Linux    wl-copy/wl-paste, then xclip, then xsel
 */
final class Clipboard
{
    /** Put $text on the system clipboard. Returns false if no tool is available. */
    public static function copy(string $text): bool
    {
        $mode = self::pipeMode(write: true);
        foreach (self::commands(write: true) as $cmd) {
            $handle = @popen($cmd . self::silence(), $mode);
            if ($handle === false) {
                continue;
            }
            @fwrite($handle, $text);
            if (pclose($handle) === 0) {
                return true;
            }
        }
        return false;
    }

    /** Read the clipboard's text contents, or null if unavailable. */
    public static function paste(): ?string
    {
        $mode = self::pipeMode(write: false);
        foreach (self::commands(write: false) as $cmd) {
            $handle = @popen($cmd . self::silence(), $mode);
            if ($handle === false) {
                continue;
            }
            $out = stream_get_contents($handle);
            if (pclose($handle) === 0 && is_string($out)) {
                return $out;
            }
        }
        return null;
    }

    /**
     * Pipe mode for popen().
     *
     * On Windows, C text mode ('w'/'r') translates LF <-> CRLF and corrupts
     * multiline clipboard text, so binary mode ('wb'/'rb') is required.
     */
    private static function pipeMode(bool $write, string $osFamily = \PHP_OS_FAMILY): string
    {
        if ($osFamily === 'Windows') {
            return $write ? 'wb' : 'rb';
        }

        return $write ? 'w' : 'r';
    }

    /**
     * Candidate commands for the current OS, in priority order.
     *
     * @return list<string>
     */
    private static function commands(bool $write, string $osFamily = \PHP_OS_FAMILY): array
    {
        return match ($osFamily) {
            'Darwin' => [$write ? 'pbcopy' : 'pbpaste'],
            'Windows' => [
                $write
                    ? 'clip'
                    : 'powershell -NoProfile -Command "$c = Get-Clipboard -Raw; if ($null -ne $c) { [Console]::Write($c) }"',
            ],
            default => $write
                ? ['wl-copy', 'xclip -selection clipboard', 'xsel --clipboard --input']
                : ['wl-paste --no-newline', 'xclip -selection clipboard -o', 'xsel --clipboard --output'],
        };
    }

    /** Swallow "command not found" noise from fallback attempts. */
    private static function silence(): string
    {
        return \PHP_OS_FAMILY === 'Windows' ? ' 2>NUL' : ' 2>/dev/null';
    }
}
