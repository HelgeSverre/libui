<?php

declare(strict_types=1);

namespace Libui\Tests;

use Libui\Button;
use Libui\Combobox;
use Libui\Entry;
use Libui\Ffi;
use Libui\Form;
use Libui\Tab;
use Libui\Tests\Support\SwallowFilter;
use Libui\Window;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for FFI marshalling helpers and the Ffi singleton.
 * Verifies that strings, structs, and handles are correctly marshalled
 * between PHP and C boundaries.
 */
#[Group('smoke')]
final class FfiMarshallingTest extends LibuiTestCase
{
    public function testFfiGetReturnsSingleton(): void
    {
        $ffi1 = Ffi::get();
        $ffi2 = Ffi::get();

        $this->assertSame(
            $ffi1,
            $ffi2,
            'Ffi::get() should return the same singleton instance',
        );
    }

    public function testFfiGetReturnsFfiInstance(): void
    {
        $ffi = Ffi::get();
        $this->assertInstanceOf(\FFI::class, $ffi);
    }

    public function testFfiRootReturnsCorrectPath(): void
    {
        $root = Ffi::root();

        // root() returns the package root (the directory containing src/), which
        // is the parent of this tests/ directory — independent of its folder name.
        $this->assertSame(\dirname(__DIR__), $root);
        $this->assertDirectoryExists($root . '/src');
        $this->assertFileExists($root . '/composer.json');
    }

    public function testFfiInitIsIdempotent(): void
    {
        // init() should be safe to call multiple times
        Ffi::init();
        Ffi::init();
        Ffi::init();

        $this->assertTrue(Ffi::isInitialized());
    }

    public function testFfiIsInitializedReturnsCorrectState(): void
    {
        // Should be initialized after setUpBeforeClass
        $this->assertTrue(Ffi::isInitialized());
    }

    public function testFfiControlUpcastsWidgetHandle(): void
    {
        $button = new Button('Test');
        $handle = $button->handle();

        $control = Ffi::control($handle);

        $this->assertInstanceOf(\FFI\CData::class, $control);
        $this->assertFalse(\FFI::isNull($control));
    }

    public function testFfiControlAcceptsDifferentWidgetTypes(): void
    {
        $button = new Button('Test');
        $entry = new Entry();

        $buttonControl = Ffi::control($button->handle());
        $entryControl = Ffi::control($entry->handle());

        $this->assertInstanceOf(\FFI\CData::class, $buttonControl);
        $this->assertInstanceOf(\FFI\CData::class, $entryControl);
    }

    public function testFfiNewCreatesCData(): void
    {
        $type = 'int';
        $cdata = Ffi::new($type);

        $this->assertInstanceOf(\FFI\CData::class, $cdata);
    }

    public function testFfiNewCreatesStruct(): void
    {
        // Test creating a struct that libui uses
        $opts = Ffi::new('uiInitOptions');

        $this->assertInstanceOf(\FFI\CData::class, $opts);
        // Size varies by platform; just verify it's a positive integer
        $this->assertGreaterThan(0, \FFI::sizeof($opts));
    }

    public function testFfiOwnedStringCopiesAndFreessString(): void
    {
        $button = new Button('Test String');

        // uiButtonText returns an owned string
        $textPtr = Ffi::get()->uiButtonText($button->handle());

        // ownedString should copy the string and free the pointer
        $text = Ffi::ownedString($textPtr);

        $this->assertSame('Test String', $text);
    }

    public function testFfiOwnedStringHandlesNull(): void
    {
        $result = Ffi::ownedString(null);
        $this->assertSame('', $result);
    }

    public function testFfiBorrowedStringCopiesWithoutFreeing(): void
    {
        // Create a C string that we control
        $ffi = Ffi::get();
        $cString = $ffi->new('char[10]');
        \FFI::memcpy($cString, 'hello', 5);
        $cString[5] = "\0"; // Null-terminate

        // borrowedString should copy but NOT free
        $text = Ffi::borrowedString($cString);

        $this->assertSame('hello', $text);
    }

    public function testFfiBorrowedStringHandlesNull(): void
    {
        $result = Ffi::borrowedString(null);
        $this->assertSame('', $result);
    }

    public function testFfiBorrowedStringAcceptsAutoMarshalledString(): void
    {
        $this->assertSame('hello', Ffi::borrowedString('hello'));

        $attrStr = Ffi::get()->uiNewAttributedString('borrowed');
        try {
            $raw = Ffi::get()->uiAttributedStringString($attrStr);
            $this->assertSame('borrowed', Ffi::borrowedString($raw));
        } finally {
            Ffi::get()->uiFreeAttributedString($attrStr);
        }
    }

    public function testLibPathResolvesCorrectLibrary(): void
    {
        // Use reflection to test the private method
        $reflection = new \ReflectionClass(Ffi::class);
        $method = $reflection->getMethod('libPath');

        $path = $method->invoke(null);

        $this->assertIsString($path);
        // Check that the path ends with a library extension
        $this->assertTrue(
            str_ends_with($path, '.dylib') || str_ends_with($path, '.so') || str_ends_with($path, '.dll'),
            "Expected library path to end with .dylib, .so, or .dll, got: {$path}",
        );

        // The file should exist (at least on macOS where it's prebuilt)
        if (\PHP_OS_FAMILY === 'Darwin') {
            $this->assertFileExists($path);
        }
    }

    public function testLibPathRespectsEnvironmentOverride(): void
    {
        // Save current value
        $original = getenv('LIBUI_LIB');

        try {
            // Create a temporary file to override with
            $tmpFile = tempnam(sys_get_temp_dir(), 'libui_test_');
            touch($tmpFile);

            // Set the override to point to our temp file
            putenv("LIBUI_LIB={$tmpFile}");

            $reflection = new \ReflectionClass(Ffi::class);
            $method = $reflection->getMethod('libPath');

            $path = $method->invoke(null);

            $this->assertSame($tmpFile, $path);

            // Clean up
            unlink($tmpFile);
        } finally {
            // Restore original
            if ($original === false) {
                putenv('LIBUI_LIB');
            } else {
                putenv("LIBUI_LIB={$original}");
            }
        }
    }

    public function testMissingLibMessageIncludesActionableAdvice(): void
    {
        $reflection = new \ReflectionClass(Ffi::class);
        $formatMessage = $reflection->getMethod('missingLibMessage');

        $message = (string) $formatMessage->invoke(null, 'lib/darwin/libui.dylib');

        $this->assertStringContainsString('composer build-lib', $message);
        $this->assertStringContainsString('LIBUI_LIB=', $message);
        $this->assertStringContainsString('lib/darwin/libui.dylib', $message);
    }

    public function testMissingLibMessageReportsActualRelativePaths(): void
    {
        $reflection = new \ReflectionClass(Ffi::class);
        $candidates = $reflection->getMethod('relativeLibCandidates');
        $formatMessage = $reflection->getMethod('missingLibMessage');

        $cases = [
            ['Darwin',  'arm64',   'lib/darwin/libui.dylib'],
            ['Darwin',  'x86_64',  'lib/darwin/libui.dylib'],
            ['Windows', 'AMD64',   'lib/windows-x86_64/libui.dll'],
            ['Linux',   'x86_64',  'lib/linux-x86_64/libui.so'],
            ['Linux',   'aarch64', 'lib/linux-aarch64/libui.so'],
        ];

        foreach ($cases as [$osFamily, $arch, $expectedRelative]) {
            $resolved = $candidates->invoke(null, $osFamily, $arch);
            $this->assertSame($expectedRelative, $resolved[0]);

            $message = (string) $formatMessage->invoke(null, $resolved[0]);
            $this->assertStringContainsString("Expected: {$expectedRelative}", $message);
            $this->assertStringNotContainsString('macOS (universal)', $message);
            $this->assertStringNotContainsString('Linux ARM64', $message);
            $this->assertStringNotContainsString('Windows x86_64', $message);
        }
    }

    public function testIsMainRunningReflectsEventLoopState(): void
    {
        $runningInside = false;

        $this->assertFalse(Ffi::isMainRunning());

        Ffi::queueMain(static function () use (&$runningInside): void {
            $runningInside = Ffi::isMainRunning();
            Ffi::quit();
        });
        Ffi::main();

        $this->assertTrue($runningInside);
        $this->assertFalse(Ffi::isMainRunning());
    }

    public function testRetainedCallbacksAreStored(): void
    {
        // Access the private property via reflection
        $reflection = new \ReflectionClass(Ffi::class);
        $property = $reflection->getProperty('retained');

        $retained = $property->getValue();

        $this->assertIsArray($retained);
    }

    public function testQueueMainRetainsCallback(): void
    {
        $ran = false;

        Ffi::queueMain(static function () use (&$ran): void {
            $ran = true;
        });

        // The callback should be retained
        $reflection = new \ReflectionClass(Ffi::class);
        $property = $reflection->getProperty('retained');

        $retainedBefore = count($property->getValue());

        // Queue another callback
        Ffi::queueMain(static function (): void {});

        $retainedAfter = count($property->getValue());

        $this->assertGreaterThan($retainedBefore, $retainedAfter);
    }

    public function testTimerRetainsCallback(): void
    {
        $reflection = new \ReflectionClass(Ffi::class);
        $property = $reflection->getProperty('retained');

        $retainedBefore = count($property->getValue());

        // Create a timer
        Ffi::timer(100, static fn (): bool => false);

        $retainedAfter = count($property->getValue());

        $this->assertGreaterThan($retainedBefore, $retainedAfter);
    }

    public function testOnShouldQuitRetainsCallback(): void
    {
        $reflection = new \ReflectionClass(Ffi::class);
        $property = $reflection->getProperty('retained');

        $retainedBefore = count($property->getValue());

        // Install should-quit handler
        Ffi::onShouldQuit(static fn (): bool => true);

        $retainedAfter = count($property->getValue());

        $this->assertGreaterThan($retainedBefore, $retainedAfter);
    }

    public function testMultipleFfiNewCallsCreateDistinctCData(): void
    {
        $cdata1 = Ffi::new('int');
        $cdata2 = Ffi::new('int');

        $this->assertNotSame($cdata1, $cdata2);
    }

    public function testFfiInstanceHasLibuiFunctions(): void
    {
        $ffi = Ffi::get();

        // Verify core libui functions are bound on the FFI instance
        // (FFI methods are dynamic and not detectable via method_exists).
        foreach (['uiInit', 'uiMain', 'uiQuit', 'uiNewButton', 'uiNewWindow'] as $fn) {
            /** @var string $fn */
            $this->assertTrue(\is_callable([$ffi, $fn]), "Expected FFI function {$fn} to be callable");
        }
    }

    public function testFfiCdefAcceptsGeneratedHeader(): void
    {
        // The header should have been successfully parsed by FFI::cdef()
        $ffi = Ffi::get();

        // If we got this far without exception, the header was accepted
        $this->assertInstanceOf(\FFI::class, $ffi);
    }

    public function testHandleTypeIsConsistent(): void
    {
        $button = new Button('Test');
        $handle = $button->handle();

        // The handle should be a CData object representing a pointer
        $this->assertInstanceOf(\FFI\CData::class, $handle);
        $this->assertFalse(\FFI::isNull($handle));
    }

    /** @return list<array{string}> */
    public static function validUtf8Strings(): array
    {
        return [
            [''],
            ['plain ASCII'],
            ['Héllo 世界 👋'],
            ["line 1\nline 2\ttab"],
        ];
    }

    #[DataProvider('validUtf8Strings')]
    public function testAssertUtf8AcceptsValidStrings(string $valid): void
    {
        $this->expectNotToPerformAssertions();
        Ffi::assertUtf8($valid);
    }

    /** @return list<array{string, string}> */
    public static function invalidUtf8Strings(): array
    {
        return [
            ['embedded NUL',                 "foo\0bar"],
            ['only NUL',                     "\0"],
            ['invalid byte 0xFF',            "\xFF"],
            ['lone continuation byte',       "\x80"],
            ['truncated multibyte sequence', "\xE2\x82"],
            ['overlong encoding',            "\xC0\xAF"],
            ['UTF-16 surrogate half',        "\xED\xA0\x80"],
        ];
    }

    #[DataProvider('invalidUtf8Strings')]
    public function testAssertUtf8RejectsInvalidAndNulStrings(string $description, string $invalid): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Widget label');
        Ffi::assertUtf8($invalid, 'Widget label');
    }

    public function testGeneratedWidgetsAndDialogsRejectInvalidUtf8AndEmbeddedNul(): void
    {
        $button = new Button('ok');
        $entry = new Entry();
        $form = new Form();
        $tab = new Tab();
        $combo = new Combobox();
        $window = new Window('Valid', 120, 100);
        $dialogs = $window->dialogs();

        foreach (["\xFF", "bad\0text"] as $bad) {
            $calls = [
                'Button::__construct' => static fn () => new Button($bad),
                'Button::setText' => static fn () => $button->setText($bad),
                'Window::__construct' => static fn () => new Window($bad, 100, 100),
                'Window::setTitle' => static fn () => $window->setTitle($bad),
                'Entry::setText' => static fn () => $entry->setText($bad),
                'Form::append' => static fn () => $form->append($bad, new Entry()),
                'Tab::append' => static fn () => $tab->append($bad, new Button('p')),
                'Combobox::append' => static fn () => $combo->append($bad),
                'Dialogs::msgBox title' => static fn () => $dialogs->msgBox($bad, 'valid'),
                'Dialogs::msgBox desc' => static fn () => $dialogs->msgBox('valid', $bad),
                'Dialogs::error title' => static fn () => $dialogs->error($bad, 'valid'),
                'Dialogs::error desc' => static fn () => $dialogs->error('valid', $bad),
            ];

            foreach ($calls as $label => $call) {
                try {
                    $call();
                    $this->fail("Expected InvalidArgumentException from {$label}.");
                } catch (\InvalidArgumentException) {
                    $this->addToAssertionCount(1);
                }
            }
        }
    }

    public function testFfiTimerRejectsNegativeMillisecondsWithoutRetainingCallback(): void
    {
        $retainedProp = new \ReflectionProperty(Ffi::class, 'retained');
        $countBefore = \count($retainedProp->getValue());

        foreach ([-1, -100, \PHP_INT_MIN] as $badMs) {
            try {
                Ffi::timer($badMs, static fn (): bool => false);
                $this->fail("Expected InvalidArgumentException for Ffi::timer({$badMs}).");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame($countBefore, \count($retainedProp->getValue()));
    }

    public function testFfiOnShouldQuitTrampolineRespectsReturnValueAndCatchesExceptions(): void
    {
        $retainedProp = new \ReflectionProperty(Ffi::class, 'retained');

        Ffi::onShouldQuit(static fn (): bool => true);
        /** @var list<callable> $retained */
        $retained = $retainedProp->getValue();
        $allowTrampoline = $retained[\count($retained) - 1];
        $this->assertSame(1, $allowTrampoline(null));

        Ffi::onShouldQuit(static fn (): bool => false);
        /** @var list<callable> $retained */
        $retained = $retainedProp->getValue();
        $vetoTrampoline = $retained[\count($retained) - 1];
        $this->assertSame(0, $vetoTrampoline(null));

        $threw = false;
        Ffi::onShouldQuit(static function () use (&$threw): bool {
            $threw = true;
            throw new \RuntimeException('should-quit error');
        });
        /** @var list<callable> $retained */
        $retained = $retainedProp->getValue();
        $throwingTrampoline = $retained[\count($retained) - 1];

        if (! \in_array('libui.swallow', \stream_get_filters(), true)) {
            \stream_filter_register('libui.swallow', SwallowFilter::class);
        }
        $filter = \stream_filter_append(\STDERR, 'libui.swallow', \STREAM_FILTER_WRITE);
        try {
            $result = $throwingTrampoline(null);
        } finally {
            if ($filter !== false) {
                \stream_filter_remove($filter);
            }
        }

        $this->assertTrue($threw);
        $this->assertSame(0, $result);
    }
}
