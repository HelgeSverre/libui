<?php

declare(strict_types=1);

namespace Libui\Tests;

use Libui\Utils\Clipboard;
use PHPUnit\Framework\TestCase;

/**
 * Verifies the clipboard helper round-trips text through the OS.
 *
 * Skipped off macOS: CI Linux/Windows runners don't ship a clipboard tool
 * (xclip/xsel/wl-copy), so there's nothing to exercise there. pbcopy/pbpaste
 * are always present on macOS.
 */
final class ClipboardTest extends TestCase
{
    public function testWindowsPasteCommandUsesRawConsoleWrite(): void
    {
        $method = new \ReflectionMethod(Clipboard::class, 'commands');

        $this->assertSame(
            ['powershell -NoProfile -Command "$c = Get-Clipboard -Raw; if ($null -ne $c) { [Console]::Write($c) }"'],
            $method->invoke(null, false, 'Windows'),
        );
        $this->assertSame(['clip'], $method->invoke(null, true, 'Windows'));
        $this->assertSame(['pbpaste'], $method->invoke(null, false, 'Darwin'));
        $this->assertSame(['pbcopy'], $method->invoke(null, true, 'Darwin'));
    }

    public function testPipeModeUsesBinaryModeOnWindowsOnly(): void
    {
        $method = new \ReflectionMethod(Clipboard::class, 'pipeMode');

        $this->assertSame('wb', $method->invoke(null, true, 'Windows'));
        $this->assertSame('rb', $method->invoke(null, false, 'Windows'));
        $this->assertSame('w', $method->invoke(null, true, 'Darwin'));
        $this->assertSame('r', $method->invoke(null, false, 'Darwin'));
        $this->assertSame('w', $method->invoke(null, true, 'Linux'));
        $this->assertSame('r', $method->invoke(null, false, 'Linux'));
    }

    public function testLinuxCommandsIncludeWaylandAndX11Fallbacks(): void
    {
        $method = new \ReflectionMethod(Clipboard::class, 'commands');

        $this->assertSame(
            ['wl-copy', 'xclip -selection clipboard', 'xsel --clipboard --input'],
            $method->invoke(null, true, 'Linux'),
        );
        $this->assertSame(
            ['wl-paste --no-newline', 'xclip -selection clipboard -o', 'xsel --clipboard --output'],
            $method->invoke(null, false, 'Linux'),
        );
    }

    public function testCopyPasteRoundTrip(): void
    {
        if (\PHP_OS_FAMILY !== 'Darwin') {
            $this->markTestSkipped('No guaranteed clipboard tool on CI Linux/Windows; verified on macOS.');
        }

        // Preserve and restore whatever the developer had copied.
        $saved = Clipboard::paste();
        try {
            $text = 'oklch(0.781 0.121 220.4) · ' . bin2hex(random_bytes(4));
            $this->assertTrue(Clipboard::copy($text), 'copy() should succeed via pbcopy');
            $this->assertSame($text, Clipboard::paste(), 'paste() should return exactly what was copied');

            $multiline = "Line 1\nLine 2\n";
            $this->assertTrue(Clipboard::copy($multiline), 'copy() should succeed for multiline text');
            $this->assertSame($multiline, Clipboard::paste(), 'paste() should preserve exact newlines');
        } finally {
            if ($saved !== null) {
                Clipboard::copy($saved);
            }
        }
    }
}
