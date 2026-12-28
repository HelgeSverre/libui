<?php

declare(strict_types=1);

namespace Libui\Tests;

use Libui\Box;
use Libui\Generated\Enum\WindowCornerStyle;
use Libui\Label;
use Libui\Menu;
use Libui\Window;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * Custom-chrome window API (titlebar drag handle, corner style, shadow).
 * Behavioral/visual effects are platform-native and not asserted headlessly;
 * these cover the binding surface (fluent returns, enum round-trip, defaults).
 */
final class WindowChromeTest extends LibuiTestCase
{
    public function testSetTitlebarReturnsSameInstance(): void
    {
        $window = new Window('Chrome', 320, 240, false);
        $bar = new Box(padded: false)->append(new Label('drag me'));
        $window->setChild($bar);

        $this->assertSame($window, $window->setBorderless(true)->setTitlebar($bar));
    }

    public function testSetTitlebarAcceptsNestedDescendant(): void
    {
        $window = new Window('Chrome', 320, 240, false);
        $root = new Box(padded: false);
        $bar = new Box(padded: false)->append(new Label('drag me'));
        $root->append($bar);
        $window->setChild($root);

        $this->assertSame($window, $window->setBorderless(true)->setTitlebar($bar));
    }

    public function testSetTitlebarAcceptsNullToClear(): void
    {
        $window = new Window('Chrome', 320, 240, false);
        $bar = new Box(padded: false)->append(new Label('drag me'));
        $window->setChild($bar);

        $this->assertSame($window, $window->setBorderless(true)->setTitlebar($bar)->setTitlebar(null));
    }

    public function testSetTitlebarRejectsUnattachedControl(): void
    {
        $window = new Window('Chrome', 320, 240, false);
        $bar = new Box(padded: false)->append(new Label('unattached'));

        $this->expectException(\LogicException::class);
        $window->setTitlebar($bar);
    }

    public function testSetTitlebarRejectsForeignWindowControl(): void
    {
        $windowA = new Window('A', 320, 240, false);
        $windowB = new Window('B', 320, 240, false);
        $bar = new Box(padded: false)->append(new Label('foreign'));
        $windowB->setChild($bar);

        $this->expectException(\LogicException::class);
        $windowA->setTitlebar($bar);
    }

    public function testSetTitlebarRejectsAnotherWindow(): void
    {
        $windowA = new Window('A', 320, 240, false);
        $windowB = new Window('B', 320, 240, false);

        $this->expectException(\LogicException::class);
        $windowA->setTitlebar($windowB);
    }

    public function testSetTitlebarRejectsSelfWindow(): void
    {
        $window = new Window('Self', 320, 240, false);

        $this->expectException(\LogicException::class);
        $window->setTitlebar($window);
    }

    public function testSetTitlebarRejectsDestroyedControl(): void
    {
        $window = new Window('Chrome', 320, 240, false);
        $bar = new Box(padded: false);
        $bar->destroy();

        $this->expectException(\LogicException::class);
        $window->setTitlebar($bar);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testSetTitlebarRejectsMenuAndMenuItem(): void
    {
        $menu = new Menu('File');
        $item = $menu->appendItem('Open');
        $window = new Window('Chrome', 320, 240, true);

        foreach ([$menu, $item] as $nonControl) {
            try {
                $window->setTitlebar($nonControl);
                $this->fail('Expected LogicException for non-uiControl titlebar.');
            } catch (\LogicException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testDetachingTitlebarFromContainerClearsWindowTitlebarBeforeDestroy(): void
    {
        $window = new Window('Chrome', 320, 240, false);
        $root = new Box(padded: false);
        $bar = new Box(padded: false)->append(new Label('drag me'));
        $root->append($bar);
        $window->setChild($root);
        $window->setTitlebar($bar);

        $titlebarProp = new \ReflectionProperty(Window::class, 'titlebar');
        $this->assertSame($bar, $titlebarProp->getValue($window));

        $root->delete(0);
        $this->assertNull($titlebarProp->getValue($window));

        // Destroying the detached bar must now be safe (no dangling native titlebar pointer).
        $bar->destroy();
        $this->assertTrue($bar->isDestroyed());
        $window->destroy();
        $this->assertTrue($window->isDestroyed());
    }

    public function testReplacingWindowChildClearsNestedTitlebarBeforeDestroy(): void
    {
        $window = new Window('Chrome', 320, 240, false);
        $root = new Box(padded: false);
        $bar = new Box(padded: false)->append(new Label('drag me'));
        $root->append($bar);
        $window->setChild($root);
        $window->setTitlebar($bar);

        $titlebarProp = new \ReflectionProperty(Window::class, 'titlebar');
        $this->assertSame($bar, $titlebarProp->getValue($window));

        $window->setChild(null);
        $this->assertNull($titlebarProp->getValue($window));

        $root->destroy();
        $this->assertTrue($root->isDestroyed());
        $this->assertTrue($bar->isDestroyed());
        $window->destroy();
        $this->assertTrue($window->isDestroyed());
    }

    public function testDestroyingWindowWithActiveTitlebarClearsTitlebarCleanly(): void
    {
        $window = new Window('Chrome', 320, 240, false);
        $bar = new Box(padded: false)->append(new Label('drag me'));
        $window->setChild($bar);
        $window->setTitlebar($bar);

        $titlebarProp = new \ReflectionProperty(Window::class, 'titlebar');
        $this->assertSame($bar, $titlebarProp->getValue($window));

        $window->destroy();
        $this->assertNull($titlebarProp->getValue($window));
        $this->assertTrue($window->isDestroyed());
        $this->assertTrue($bar->isDestroyed());
    }

    public function testKeepAboveUsesBoolAndRoundTrips(): void
    {
        $window = new Window('Chrome', 320, 240, false);

        $this->assertFalse($window->keepAbove());
        $this->assertSame($window, $window->setKeepAbove(true));
        $this->assertTrue($window->keepAbove());
        $this->assertSame($window, $window->setKeepAbove(false));
        $this->assertFalse($window->keepAbove());
    }

    public function testCornerStyleRoundTrips(): void
    {
        $window = new Window('Chrome', 320, 240, false);

        $this->assertSame($window, $window->setCornerStyle(WindowCornerStyle::Rounded));
        $this->assertSame(WindowCornerStyle::Rounded, $window->cornerStyle());

        $window->setCornerStyle(WindowCornerStyle::RoundedSmall);
        $this->assertSame(WindowCornerStyle::RoundedSmall, $window->cornerStyle());

        $window->setCornerStyle(WindowCornerStyle::None);
        $this->assertSame(WindowCornerStyle::None, $window->cornerStyle());
    }

    public function testShadowDefaultsOnAndToggles(): void
    {
        $window = new Window('Chrome', 320, 240, false);

        $this->assertTrue($window->shadow(), 'borderless chrome windows keep a shadow by default');
        $this->assertSame($window, $window->setShadow(false));
        $this->assertFalse($window->shadow());
        $window->setShadow(true);
        $this->assertTrue($window->shadow());
    }
}
