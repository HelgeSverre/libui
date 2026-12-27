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

        $this->assertSame($window, $window->setBorderless(true)->setTitlebar($bar));
    }

    public function testSetTitlebarAcceptsNullToClear(): void
    {
        $window = new Window('Chrome', 320, 240, false);
        $bar = new Box(padded: false)->append(new Label('drag me'));

        $this->assertSame($window, $window->setBorderless(true)->setTitlebar($bar)->setTitlebar(null));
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
    public function testSetTitlebarRejectsMenu(): void
    {
        $menu = new Menu('File');
        $window = new Window('Chrome', 320, 240, true);

        $this->expectException(\LogicException::class);
        $window->setTitlebar($menu);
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
        $this->assertSame(WindowCornerStyle::Rounded, $window->getCornerStyle());
        $this->assertSame(WindowCornerStyle::Rounded, $window->cornerStyle());

        $window->setCornerStyle(WindowCornerStyle::RoundedSmall);
        $this->assertSame(WindowCornerStyle::RoundedSmall, $window->getCornerStyle());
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
