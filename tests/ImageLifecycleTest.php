<?php

declare(strict_types=1);

namespace Libui\Tests;

use Libui\Image;
use Libui\Lifecycle;
use Libui\TableModel;
use Libui\TableModelDelegate;

/**
 * The {@see Lifecycle} registry side of {@see Image}: every image registers on
 * construction, free() is idempotent and de-registers, and freeAll() frees
 * models BEFORE images so a model's lazy fallback Image (see
 * {@see TableModel::imageValue()}) is never pulled out from under it.
 *
 * Like {@see TableLifecycleRegistryTest}, freeAll()'s full sweep can only be
 * driven safely against bare resources here — the shared PHPUnit process
 * accumulates live uiImages/uiTableModels from other FFI tests whose owners are
 * still alive, and freeing one of those would abort libui. So we assert the
 * in-process register / unregister / idempotent-free / ordering contract using
 * resources we own end-to-end.
 */
final class ImageLifecycleTest extends LibuiTestCase
{
    public function testConstructedImageRegistersAndUnregistersOnFree(): void
    {
        $image = new Image(4.0, 4.0);

        // A freshly constructed image is in the registry; unregister returns it
        // to our sole ownership without freeing (handle still valid).
        Lifecycle::unregisterImage($image);
        $this->assertFalse(\FFI::isNull($image->handle()), 'unregister must not free the image');

        // Re-register so free() exercises the de-register path, then free.
        Lifecycle::registerImage($image);
        $image->free();
        $this->assertTrue($image->isFreed(), 'free() should mark the image as freed');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('This native image has been freed.');
        $image->handle();
    }

    public function testFreeIsIdempotentAndDeRegisters(): void
    {
        $this->expectNotToPerformAssertions();

        $image = new Image(8.0, 8.0);
        $image->free(); // frees + de-registers
        $image->free(); // must be a no-op; a double uiFreeImage aborts libui

        // De-registering an already-removed image must not error.
        Lifecycle::unregisterImage($image);
    }

    public function testUnregisterUnknownImageIsNoOp(): void
    {
        $this->expectNotToPerformAssertions();

        $image = new Image(2.0, 2.0);
        $image->free();
        Lifecycle::unregisterImage($image); // already gone — no error
    }

    /**
     * Drop-path regression: a model and its fallback Image must tear down in the
     * model-before-image order freeAll() uses. We reproduce that order against a
     * bare model (no Table attached, always safe to free) plus an Image, proving
     * the sequence libui requires does not abort. Reversing it (image first)
     * would risk a use-after-free if the model's teardown still touched the
     * image — the very bug the ordering prevents.
     */
    public function testModelIsFreedBeforeImageOrdering(): void
    {
        $this->expectNotToPerformAssertions();

        $delegate = new class extends TableModelDelegate {
            public function numColumns(): int
            {
                return 1;
            }

            public function numRows(): int
            {
                return 1;
            }

            public function cellValue(int $row, int $column): string
            {
                return 'x';
            }
        };

        $model = new TableModel($delegate);
        $image = new Image(1.0, 1.0);

        // Same order as Lifecycle::freeAll(): models first, then images.
        $model->free();
        $image->free();
    }

    /**
     * @return array{code: int, stdout: string, stderr: string}
     */
    private function runLifecycleSubprocess(string $mode): array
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

    public function testUnfreedImageIsSweptByLifecycleFreeAllInSubprocess(): void
    {
        $result = $this->runLifecycleSubprocess('image-auto');

        $this->assertSame(
            0,
            $result['code'],
            'Lifecycle::freeAll() must sweep live Image instances before uiUninit(); stderr: ' . $result['stderr'],
        );
        $this->assertSame('', $result['stderr']);
    }

    public function testTableModelFallbackImageIsSweptByLifecycleFreeAllInSubprocess(): void
    {
        $result = $this->runLifecycleSubprocess('fallback-image-auto');

        $this->assertSame(
            0,
            $result['code'],
            'Lifecycle::freeAll() must free TableModel before its lazy fallback Image; stderr: ' . $result['stderr'],
        );
        $this->assertStringContainsString('blank fallback', $result['stderr']);
        $this->assertStringNotContainsString('Leaked data', $result['stderr']);
    }
}
