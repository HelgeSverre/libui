<?php

declare(strict_types=1);

namespace Libui\Tests;

use Libui\Control;
use Libui\Exception\MenuOrderException;
use Libui\Menu;
use Libui\MenuItem;
use Libui\Window;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * Tests for the hardened Menu facade: menu-ordering enforcement and the clean
 * single-argument onClick handler.
 *
 * Every test that creates a real libui menu (or a Window then a menu) runs in a
 * separate process: libui finalizes its menu list at first window creation and
 * aborts on any later uiNewMenu, so the shared PHPUnit process (where earlier
 * suites already created Windows) cannot host these. resetMenuLock()
 * keeps the PHP-side ordering checks order-independent; process isolation gives
 * each test a fresh libui session for the C-side menu list.
 */
#[Group('smoke')]
final class MenuTest extends LibuiTestCase
{
    protected function setUp(): void
    {
        Window::resetMenuLock();
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testMenuCreatedBeforeAnyWindowSucceeds(): void
    {
        $menu = new Menu('File');
        $this->assertInstanceOf(Menu::class, $menu);
    }

    public function testMenuCreatedAfterWindowThrowsMenuOrderException(): void
    {
        new Window('W', 100, 100, false);

        $this->expectException(MenuOrderException::class);
        $this->expectExceptionMessageMatches('/before the first window/i');

        new Menu('Late');
    }

    public function testMenuOrderExceptionIsLogicException(): void
    {
        $exception = new MenuOrderException('boom');
        $this->assertInstanceOf(\LogicException::class, $exception);
    }

    public function testWindowMenusLockedFlagFlipsOnFirstWindow(): void
    {
        $this->assertFalse(Window::menusLocked());
        new Window('W', 100, 100, false);
        $this->assertTrue(Window::menusLocked());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testMultipleMenusBeforeWindowAllSucceed(): void
    {
        $a = new Menu('File');
        $b = new Menu('Edit');
        $c = new Menu('Help');

        $this->assertInstanceOf(Menu::class, $a);
        $this->assertInstanceOf(Menu::class, $b);
        $this->assertInstanceOf(Menu::class, $c);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testMenuItemOnClickReturnsThisForChaining(): void
    {
        $menu = new Menu('File');
        $item = $menu->appendItem('X');

        $this->assertSame($item, $item->onClick(static fn () => null));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testMenuItemOnClickAcceptsSingleArgHandler(): void
    {
        $menu = new Menu('File');
        $item = $menu->appendItem('Y');

        // Binding a single-arg handler must succeed and return the same item.
        $this->assertSame($item, $item->onClick(static fn (MenuItem $i) => null));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAppendItemWithInlineOnClickReturnsMenuItem(): void
    {
        $menu = new Menu('File');
        $item = $menu->appendItem('Open', static fn (MenuItem $i) => null);

        $this->assertInstanceOf(MenuItem::class, $item);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAppendCheckItemWithInlineOnClickReturnsMenuItem(): void
    {
        $menu = new Menu('View');
        $item = $menu->appendCheckItem('Toolbar', static fn (MenuItem $i) => null);

        $this->assertInstanceOf(MenuItem::class, $item);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testStandardItemsReturnHandWrappedMenuItemWithOnClick(): void
    {
        // Regression: appendQuitItem/About/Preferences must return the hand-written
        // MenuItem (which has onClick), not Generated\MenuItem — otherwise wiring a
        // handler on a standard item is a fatal "undefined method onClick". Examples
        // aren't analysed by PHPStan, so this guards it from the test suite.
        $menu = new Menu('App');

        // assertInstanceOf is the guard: a regressed Generated\MenuItem (no onClick)
        // would NOT satisfy the hand-written Libui\MenuItem type.
        foreach ([$menu->appendQuitItem(), $menu->appendPreferencesItem(), $menu->appendAboutItem()] as $item) {
            $this->assertInstanceOf(MenuItem::class, $item);
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testOnClickHandlerExceptionIsCaughtNotFatal(): void
    {
        $menu = new Menu('File');
        $item = $menu->appendItem('Boom');

        // Binding a throwing handler must not throw at bind time; the actual
        // invocation (which needs the event loop) swallows the exception.
        $result = $item->onClick(static function (MenuItem $i): void {
            throw new \RuntimeException('boom');
        });

        $this->assertSame($item, $result, 'Binding a throwing handler should not throw');
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAllMenuAppendMethodsThrowMenuOrderExceptionAfterWindow(): void
    {
        $menu = new Menu('File');
        new Window('Lock', 100, 100, true);

        $calls = [
            'appendItem' => static fn () => $menu->appendItem('Late'),
            'appendCheckItem' => static fn () => $menu->appendCheckItem('Late check'),
            'appendSeparator' => $menu->appendSeparator(...),
            'appendQuitItem' => $menu->appendQuitItem(...),
            'appendPreferencesItem' => $menu->appendPreferencesItem(...),
            'appendAboutItem' => $menu->appendAboutItem(...),
        ];

        foreach ($calls as $name => $call) {
            try {
                $call();
                $this->fail("Expected MenuOrderException from Menu::{$name}() after Window creation.");
            } catch (MenuOrderException $e) {
                $this->assertStringContainsString($name, $e->getMessage());
            }
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testQuitItemRejectsOnClickAndOnClicked(): void
    {
        $menu = new Menu('App');
        $quit = $menu->appendQuitItem();

        try {
            $quit->onClick(static fn () => null);
            $this->fail('Expected LogicException when calling onClick() on a Quit item.');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('App::onShouldQuit()', $e->getMessage());
            $this->assertStringContainsString('Ffi::onShouldQuit()', $e->getMessage());
        }

        try {
            $quit->onClicked(static fn () => null);
            $this->fail('Expected LogicException when calling onClicked() on a Quit item.');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('App::onShouldQuit()', $e->getMessage());
            $this->assertStringContainsString('Ffi::onShouldQuit()', $e->getMessage());
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testMenuAppendAvoidsDoubleControlLiveRegistration(): void
    {
        $liveProp = new \ReflectionProperty(Control::class, 'live');

        $menu = new Menu('File');
        /** @var \SplObjectStorage<Control, null> $live */
        $live = $liveProp->getValue();
        $countAfterMenu = \count($live);

        $menu->appendItem('Open');
        $this->assertSame($countAfterMenu + 1, \count($live));

        $menu->appendCheckItem('Wrap');
        $this->assertSame($countAfterMenu + 2, \count($live));

        $menu->appendPreferencesItem();
        $this->assertSame($countAfterMenu + 3, \count($live));

        $menu->appendAboutItem();
        $this->assertSame($countAfterMenu + 4, \count($live));

        $menu->appendQuitItem();
        $this->assertSame($countAfterMenu + 5, \count($live));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testPreferencesAndAboutItemsAcceptInlineOnClick(): void
    {
        $menu = new Menu('App');
        $receivedPrefs = null;
        $receivedAbout = null;

        $prefs = $menu->appendPreferencesItem(static function (MenuItem $item) use (&$receivedPrefs): void {
            $receivedPrefs = $item;
        });
        $callbacksAfterPrefs = Control::retainedCallbacks();
        $prefsTrampoline = $callbacksAfterPrefs[\count($callbacksAfterPrefs) - 1];

        $about = $menu->appendAboutItem(static function (MenuItem $item) use (&$receivedAbout): void {
            $receivedAbout = $item;
        });
        $callbacksAfterAbout = Control::retainedCallbacks();
        $aboutTrampoline = $callbacksAfterAbout[\count($callbacksAfterAbout) - 1];

        $prefsTrampoline(null, null, null);
        $aboutTrampoline(null, null, null);

        $this->assertSame($prefs, $receivedPrefs);
        $this->assertSame($about, $receivedAbout);
    }
}
