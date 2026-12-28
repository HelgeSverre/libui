<?php

declare(strict_types=1);

namespace Libui\Tests;

use Libui\Box;
use Libui\Button;
use Libui\Checkbox;
use Libui\Control;
use Libui\Entry;
use Libui\Label;
use Libui\Testing\Inspect;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for the base Control class that all widgets inherit from.
 * Verifies the common uiControl verbs and the callback retention mechanism.
 */
#[Group('smoke')]
final class ControlTest extends LibuiTestCase
{
    public function testHandleReturnsNonNullFfiCData(): void
    {
        $button = new Button('Test');
        $handle = $button->handle();

        $this->assertInstanceOf(\FFI\CData::class, $handle);
        $this->assertFalse(\FFI::isNull($handle));
    }

    public function testAsControlReturnsUiControlPointer(): void
    {
        $button = new Button('Test');
        $control = $button->asControl();

        $this->assertInstanceOf(\FFI\CData::class, $control);
        $this->assertFalse(\FFI::isNull($control));
    }

    public function testVisibleReturnsBoolean(): void
    {
        // GTK widgets start hidden until added to a container (uiUnixControlDefaultSetContainer
        // shows the widget on first attach unless explicitly hidden). Attaching to a Box gives
        // the same cross-platform default-visible baseline on macOS, Windows, and Linux/GTK.
        $box = new Box();
        $button = new Button('Test');
        $box->append($button);

        $this->assertTrue($button->visible());

        $button->hide();
        $this->assertFalse($button->visible());

        $button->show();
        $this->assertTrue($button->visible());
    }

    public function testEnabledDefaultsToTrueForNewWidgets(): void
    {
        $button = new Button('Test');
        $this->assertTrue($button->enabled());
    }

    public function testToplevelDefaultsToFalseForChildWidgets(): void
    {
        $button = new Button('Test');
        $this->assertFalse($button->toplevel());
    }

    public function testShowReturnsThisForChaining(): void
    {
        $button = new Button('Test');
        $result = $button->show();

        $this->assertSame($button, $result);
    }

    public function testHideReturnsThisForChaining(): void
    {
        $button = new Button('Test');
        $result = $button->hide();

        $this->assertSame($button, $result);
    }

    public function testEnableReturnsThisForChaining(): void
    {
        $button = new Button('Test');
        $button->disable();
        $result = $button->enable();

        $this->assertSame($button, $result);
    }

    public function testDisableReturnsThisForChaining(): void
    {
        $button = new Button('Test');
        $result = $button->disable();

        $this->assertSame($button, $result);
    }

    public function testEnableDisableRoundTrip(): void
    {
        $button = new Button('Test');

        $this->assertTrue($button->enabled());

        $button->disable();
        $this->assertFalse($button->enabled());

        $button->enable();
        $this->assertTrue($button->enabled());
    }

    public function testDestroyDoesNotThrow(): void
    {
        $button = new Button('Test');
        $button->destroy();

        $this->assertTrue($button->isDestroyed(), 'destroy() should mark the control destroyed');
    }

    public function testDestroyIsIdempotent(): void
    {
        $button = new Button('Test');

        $button->destroy();
        // A second destroy() must be a no-op, not a second uiControlDestroy() on
        // an already-freed pointer (which crashes the process).
        $button->destroy();

        $this->assertTrue($button->isDestroyed());
    }

    public function testCallbackRetentionBindsWithoutError(): void
    {
        $button = new Button('Test');

        $registered = Inspect::callbacksRegisteredBy(static function () use ($button): void {
            $button->onClicked(static function (): void {});
        });

        $this->assertSame(1, $registered);
    }

    public function testControlIsAbstractBaseClass(): void
    {
        $this->assertTrue(
            new \ReflectionClass(Control::class)->isAbstract(),
            'Control should be an abstract base class',
        );
    }

    public function testAllWidgetsExtendControl(): void
    {
        $widgets = [
            Button::class,
            Label::class,
            Checkbox::class,
            Entry::class,
        ];

        foreach ($widgets as $widgetClass) {
            $this->assertTrue(
                new \ReflectionClass($widgetClass)->isSubclassOf(Control::class),
                "{$widgetClass} should extend Control",
            );
        }
    }
}
