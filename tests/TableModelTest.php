<?php

declare(strict_types=1);

namespace Libui\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Regression coverage for the uiTableModel leak: libui's allocation tracker
 * aborts inside uiUninit() (SIGTRAP) when a uiTableModel created via
 * uiNewTableModel() is never freed with uiFreeTableModel().
 *
 * uiUninit() aborts the whole process, so the lifecycle can't run in the shared
 * PHPUnit process — each case is driven through tests/Fixtures/table-lifecycle.php in its
 * own subprocess and asserted by exit code. The 'leak' runner traps the SIGTRAP
 * and _exit()s with a non-zero code, so the abort stays a clean process exit
 * instead of an OS-level crash (no ReportCrash .ips, no "quit unexpectedly").
 */
final class TableModelTest extends TestCase
{
    /**
     * Run the lifecycle runner in $mode and capture exit code, stdout, and stderr.
     *
     * @return array{code: int, stdout: string, stderr: string}
     */
    private function runModelLifecycleProbe(string $mode): array
    {
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $proc = proc_open(
            [\PHP_BINARY, __DIR__ . '/Fixtures/table-lifecycle.php', $mode],
            $descriptors,
            $pipes,
        );
        $this->assertIsResource($proc, 'Failed to launch lifecycle subprocess');

        fclose($pipes[0]);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);

        return ['code' => $code, 'stdout' => $stdout, 'stderr' => $stderr];
    }

    public function testFreedModelLetsUninitExitCleanly(): void
    {
        $result = $this->runModelLifecycleProbe('freed');
        $this->assertSame(
            0,
            $result['code'],
            'TableModel::free() should release the model so uiUninit() exits cleanly; stderr: ' . $result['stderr'],
        );
        $this->assertSame('', $result['stderr']);
    }

    public function testFreeIsIdempotent(): void
    {
        $result = $this->runModelLifecycleProbe('double-free');
        $this->assertSame(
            0,
            $result['code'],
            'calling free() twice must be a no-op, not a double-free abort; stderr: ' . $result['stderr'],
        );
        $this->assertSame('', $result['stderr']);
    }

    public function testForgottenFreeDoesNotAbort(): void
    {
        // No explicit free(): Ffi::uninit() must free the model via the Lifecycle
        // registry and exit cleanly — the footgun is neutralised.
        $result = $this->runModelLifecycleProbe('auto');
        $this->assertSame(
            0,
            $result['code'],
            'a forgotten free() must be swept up by Lifecycle::freeAll() in uninit(); stderr: ' . $result['stderr'],
        );
        $this->assertSame('', $result['stderr']);
    }

    public function testLeakDetectorStillLiveWhenUnregistered(): void
    {
        // libui's leak-abort for an unfreed uiTableModel lives in darwin/table.m;
        // the GTK/Windows backends free quietly, so this negative control is macOS-only.
        if (\PHP_OS_FAMILY !== 'Darwin') {
            $this->markTestSkipped('uiTableModel leak-abort in uiUninit() is macOS-only.');
        }

        // The 'leak' runner unregisters the model from Lifecycle so freeAll() can't
        // rescue it; the detector must still fire, proving the negative control.
        $result = $this->runModelLifecycleProbe('leak');
        $this->assertNotSame(
            0,
            $result['code'],
            'an unregistered, unfreed model must still abort in uiUninit()',
        );
        $this->assertStringContainsString('uiTableModel', $result['stderr']);
        $this->assertStringContainsString('Leaked data', $result['stderr']);
    }
}
