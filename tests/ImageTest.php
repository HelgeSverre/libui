<?php

declare(strict_types=1);

namespace Libui\Tests;

use Libui\Image;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for the {@see Image} helper: construction, RGBA validation, and the
 * optional GD-backed PNG decoder.
 */
#[Group('smoke')]
final class ImageTest extends LibuiTestCase
{
    public function testConstructCreatesHandle(): void
    {
        $image = new Image(16.0, 16.0);
        $this->assertFalse($image->isFreed());
        $this->assertFalse(\FFI::isNull($image->handle()));
        $image->free();
        $this->assertTrue($image->isFreed());
    }

    public function testConstructRejectsNonPositiveOrNonFiniteDimensions(): void
    {
        foreach ([[0.0, 4.0], [4.0, 0.0], [-1.0, 4.0], [4.0, -2.0], [\NAN, 4.0], [4.0, \INF]] as [$w, $h]) {
            try {
                new Image($w, $h);
                $this->fail("Expected InvalidArgumentException for {$w}x{$h}");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testFreeIsIdempotent(): void
    {
        $image = new Image(8.0, 8.0);
        $image->free();
        $image->free(); // must not throw or double-free
        $this->assertTrue($image->isFreed());
    }

    public function testHandleThrowsAfterFree(): void
    {
        $image = new Image(8.0, 8.0);
        $image->free();

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('This native image has been freed.');
        $image->handle();
    }

    public function testFromRgbaAcceptsExactBuffer(): void
    {
        $width = 4;
        $height = 4;
        $pixels = str_repeat("\xFF\x00\x00\xFF", $width * $height); // solid red

        $image = Image::fromRgba($pixels, $width, $height);
        $this->assertFalse(\FFI::isNull($image->handle()));
        $image->free();
    }

    public function testFromRgbaRejectsTooShortBuffer(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Image::fromRgba(str_repeat("\xFF", 10), 4, 4); // need 64 bytes
    }

    public function testFromRgbaRejectsTooLongBuffer(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Image::fromRgba(str_repeat("\xFF", 128), 4, 4); // need 64 bytes
    }

    public function testFromRgbaRejectsNonPositiveDimensions(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Image::fromRgba('', 0, 4);
    }

    public function testAppendReturnsSameInstanceForChaining(): void
    {
        $image = new Image(4.0, 4.0);
        try {
            $pixels1x = str_repeat("\xFF\x00\x00\xFF", 4 * 4);
            $pixels2x = str_repeat("\x00\xFF\x00\xFF", 8 * 8);

            $result = $image
                ->append($pixels1x, 4, 4, 16)
                ->append($pixels2x, 8, 8, 32);

            $this->assertSame($image, $result);
            $this->assertFalse($image->isFreed());
        } finally {
            $image->free();
        }
    }

    public function testAppendRejectsFreedImage(): void
    {
        $image = new Image(4.0, 4.0);
        $image->free();

        $this->expectException(\LogicException::class);
        $image->append(str_repeat("\x00", 64), 4, 4, 16);
    }

    public function testAppendRejectsTooSmallStride(): void
    {
        $image = new Image(4.0, 4.0);
        try {
            $this->expectException(\InvalidArgumentException::class);
            $image->append(str_repeat("\x00", 64), 4, 4, 4); // stride must be >= 16
        } finally {
            $image->free();
        }
    }

    public function testAppendRejectsTooSmallBuffer(): void
    {
        $image = new Image(4.0, 4.0);
        try {
            $this->expectException(\InvalidArgumentException::class);
            $image->append(str_repeat("\x00", 16), 4, 4, 16); // need 64 bytes
        } finally {
            $image->free();
        }
    }

    public function testAppendAcceptsPaddedByteStride(): void
    {
        $image = new Image(2.0, 2.0);
        try {
            // 2px wide = 8 bytes of RGBA per row, padded to 16-byte stride (32 bytes total).
            $pixels = str_repeat("\xFF\x00\x00\xFF\x00\xFF\x00\xFF" . str_repeat("\x00", 8), 2);
            $result = $image->append($pixels, 2, 2, 16);
            $this->assertSame($image, $result);
            $this->assertFalse($image->isFreed());
        } finally {
            $image->free();
        }
    }

    public function testAppendRejectsDimensionsOrStrideExceedingInt32(): void
    {
        $image = new Image(4.0, 4.0);
        $cases = [
            // pixelWidth > INT32_MAX
            [0x80000000,  1,          4],
            // 4 * pixelWidth > INT32_MAX (536_870_912 * 4 = 2_147_483_648)
            [536_870_912, 1,          0x7FFFFFFF],
            // pixelHeight > INT32_MAX
            [1,           0x80000000, 4],
            // byteStride > INT32_MAX
            [1,           1,          0x80000000],
        ];

        try {
            foreach ($cases as [$w, $h, $stride]) {
                try {
                    $image->append("\x00\x00\x00\x00", $w, $h, $stride);
                    $this->fail("Expected InvalidArgumentException for {$w}x{$h} stride {$stride}");
                } catch (\InvalidArgumentException) {
                    $this->addToAssertionCount(1);
                }
            }
        } finally {
            $image->free();
        }
    }

    public function testFromRgbaRejectsDimensionsExceedingInt32(): void
    {
        $cases = [
            [0x80000000, 1],
            [536_870_912, 1],
            [1, 0x80000000],
        ];

        foreach ($cases as [$w, $h]) {
            try {
                Image::fromRgba('', $w, $h);
                $this->fail("Expected InvalidArgumentException for {$w}x{$h}");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testFromPngDecodesIndexedPalettePng(): void
    {
        if (! \extension_loaded('gd')) {
            $this->markTestSkipped('GD extension not available');
        }

        // imagecreate() produces a palette-based (non-truecolor) image.
        $gd = imagecreate(2, 2);
        $this->assertNotFalse($gd);
        $this->assertFalse(imageistruecolor($gd));
        $red = (int) imagecolorallocate($gd, 255, 0, 0);
        $blue = (int) imagecolorallocate($gd, 0, 0, 255);
        imagesetpixel($gd, 0, 0, $red);
        imagesetpixel($gd, 1, 1, $blue);

        $path = tempnam(sys_get_temp_dir(), 'libui_img_pal_') . '.png';
        imagepng($gd, $path);

        try {
            $image = Image::fromPng($path);
            $this->assertFalse($image->isFreed());
            $this->assertFalse(\FFI::isNull($image->handle()));
            $image->free();
        } finally {
            @unlink($path);
        }
    }

    public function testFromPngRejectsCorruptPngFile(): void
    {
        if (! \extension_loaded('gd')) {
            $this->markTestSkipped('GD extension not available');
        }

        $path = tempnam(sys_get_temp_dir(), 'libui_img_corrupt_') . '.png';
        file_put_contents($path, 'not a valid png payload');

        try {
            $this->expectException(\RuntimeException::class);
            Image::fromPng($path);
        } finally {
            @unlink($path);
        }
    }

    public function testFromPngDecodesOpaquePixels(): void
    {
        if (! \extension_loaded('gd')) {
            $this->markTestSkipped('GD extension not available');
        }

        // Build a tiny 2x2 PNG: a known set of opaque colours.
        $gd = imagecreatetruecolor(2, 2);
        imagesavealpha($gd, true);
        imagesetpixel($gd, 0, 0, (int) imagecolorallocate($gd, 255, 0, 0));
        imagesetpixel($gd, 1, 0, (int) imagecolorallocate($gd, 0, 255, 0));
        imagesetpixel($gd, 0, 1, (int) imagecolorallocate($gd, 0, 0, 255));
        imagesetpixel($gd, 1, 1, (int) imagecolorallocate($gd, 255, 255, 255));

        $path = tempnam(sys_get_temp_dir(), 'libui_img_') . '.png';
        imagepng($gd, $path);

        try {
            $image = Image::fromPng($path);
            $this->assertFalse(\FFI::isNull($image->handle()));
            $image->free();
        } finally {
            @unlink($path);
        }
    }

    public function testFromPngDecodesAlphaPixels(): void
    {
        if (! \extension_loaded('gd')) {
            $this->markTestSkipped('GD extension not available');
        }

        $gd = imagecreatetruecolor(3, 1);
        imagealphablending($gd, false);
        imagesavealpha($gd, true);
        imagesetpixel($gd, 0, 0, (int) imagecolorallocatealpha($gd, 255, 0, 0, 0));
        imagesetpixel($gd, 1, 0, (int) imagecolorallocatealpha($gd, 0, 255, 0, 64));
        imagesetpixel($gd, 2, 0, (int) imagecolorallocatealpha($gd, 0, 0, 255, 127));

        $path = tempnam(sys_get_temp_dir(), 'libui_img_alpha_') . '.png';
        imagepng($gd, $path);

        try {
            $image = Image::fromPng($path);
            $this->assertFalse($image->isFreed());
            $this->assertFalse(\FFI::isNull($image->handle()));
            $image->free();
        } finally {
            @unlink($path);
        }
    }

    public function testFromPngRejectsMissingFile(): void
    {
        if (! \extension_loaded('gd')) {
            $this->markTestSkipped('GD extension not available');
        }

        $this->expectException(\RuntimeException::class);
        Image::fromPng('/nonexistent/path/to/file.png');
    }
}
