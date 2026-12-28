<?php

declare(strict_types=1);

namespace Libui\Tests;

use Libui\Control;
use Libui\Exception\MenuOrderException;
use Libui\Menu;
use Libui\MenuItem;
use Libui\Tests\Support\SwallowFilter;
use Libui\Window;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * Tests for the hardened Menu facade: menu-ordering enforcement and the clean
 * single-argument onClicked handler.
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
        Menu::resetStandardItems();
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
    public function testMenuItemOnClickedReturnsThisForChaining(): void
    {
        $menu = new Menu('File');
        $item = $menu->appendItem('X');

        $this->assertSame($item, $item->onClicked(static fn () => null));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testMenuItemOnClickedPassesOnlyMenuItem(): void
    {
        $menu = new Menu('File');
        $item = $menu->appendItem('Y');

        $receivedArgs = null;
        $this->assertSame($item, $item->onClicked(static function (MenuItem ...$args) use (&$receivedArgs): void {
            $receivedArgs = $args;
        }));

        $callbacks = Control::retainedCallbacks();
        $trampoline = $callbacks[\count($callbacks) - 1];
        $trampoline(null, null, null);

        $this->assertSame([$item], $receivedArgs);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAppendItemWithInlineOnClickedReturnsMenuItem(): void
    {
        $menu = new Menu('File');
        $item = $menu->appendItem('Open', onClicked: static fn (MenuItem $i) => null);

        $this->assertInstanceOf(MenuItem::class, $item);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAppendCheckItemWithInlineOnClickedReturnsMenuItem(): void
    {
        $menu = new Menu('View');
        $item = $menu->appendCheckItem('Toolbar', onClicked: static fn (MenuItem $i) => null);

        $this->assertInstanceOf(MenuItem::class, $item);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testStandardItemsReturnHandWrappedMenuItemWithOnClicked(): void
    {
        // Regression: appendQuitItem/About/Preferences must return the hand-written
        // MenuItem (which has onClicked), not Generated\MenuItem.
        $menu = new Menu('App');

        foreach ([$menu->appendQuitItem(), $menu->appendPreferencesItem(), $menu->appendAboutItem()] as $item) {
            $this->assertInstanceOf(MenuItem::class, $item);
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testOnClickedHandlerExceptionIsCaughtNotFatal(): void
    {
        $menu = new Menu('File');
        $item = $menu->appendItem('Boom');
        $invoked = false;

        // Binding a throwing handler must not throw at bind time; invoking the
        // trampoline swallows the exception instead of unwinding into C.
        $result = $item->onClicked(static function (MenuItem $i) use (&$invoked): void {
            $invoked = true;
            throw new \RuntimeException('boom');
        });

        $this->assertSame($item, $result, 'Binding a throwing handler should not throw');

        if (! in_array('libui.swallow', stream_get_filters(), true)) {
            stream_filter_register('libui.swallow', SwallowFilter::class);
        }
        $filter = stream_filter_append(\STDERR, 'libui.swallow', \STREAM_FILTER_WRITE);
        try {
            $callbacks = Control::retainedCallbacks();
            $trampoline = $callbacks[\count($callbacks) - 1];
            $trampoline(null, null, null);
        } finally {
            if ($filter !== false) {
                stream_filter_remove($filter);
            }
        }

        $this->assertTrue($invoked, 'Throwing handler should have run and had its exception caught');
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
    public function testQuitItemRejectsOnClicked(): void
    {
        $menu = new Menu('App');
        $quit = $menu->appendQuitItem();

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
    public function testPreferencesAndAboutItemsAcceptInlineOnClicked(): void
    {
        $menu = new Menu('App');
        $receivedPrefs = null;
        $receivedAbout = null;

        $prefs = $menu->appendPreferencesItem(onClicked: static function (MenuItem $item) use (&$receivedPrefs): void {
            $receivedPrefs = $item;
        });
        $callbacksAfterPrefs = Control::retainedCallbacks();
        $prefsTrampoline = $callbacksAfterPrefs[\count($callbacksAfterPrefs) - 1];

        $about = $menu->appendAboutItem(onClicked: static function (MenuItem $item) use (&$receivedAbout): void {
            $receivedAbout = $item;
        });
        $callbacksAfterAbout = Control::retainedCallbacks();
        $aboutTrampoline = $callbacksAfterAbout[\count($callbacksAfterAbout) - 1];

        $prefsTrampoline(null, null, null);
        $aboutTrampoline(null, null, null);

        $this->assertSame($prefs, $receivedPrefs);
        $this->assertSame($about, $receivedAbout);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testDuplicateStandardItemsAreRejectedAcrossMenus(): void
    {
        $menuA = new Menu('App');
        $menuB = new Menu('Help');

        $menuA->appendQuitItem();
        $menuA->appendPreferencesItem();
        $menuA->appendAboutItem();

        foreach ([
            'same menu quit' => $menuA->appendQuitItem(...),
            'second menu quit' => $menuB->appendQuitItem(...),
            'same menu prefs' => $menuA->appendPreferencesItem(...),
            'second menu prefs' => $menuB->appendPreferencesItem(...),
            'same menu about' => $menuA->appendAboutItem(...),
            'second menu about' => $menuB->appendAboutItem(...),
        ] as $case => $call) {
            try {
                $call();
                $this->fail("Expected LogicException for duplicate standard item ({$case}).");
            } catch (\LogicException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testCheckedAndSetCheckedRejectNonCheckItemsAndWorkOnCheckItems(): void
    {
        $menu = new Menu('File');
        $regular = $menu->appendItem('Open');
        $quit = $menu->appendQuitItem();
        $prefs = $menu->appendPreferencesItem();
        $about = $menu->appendAboutItem();
        $check = $menu->appendCheckItem('Word Wrap');

        foreach ([$regular, $quit, $prefs, $about] as $nonCheck) {
            try {
                $nonCheck->checked();
                $this->fail('Expected LogicException from checked() on non-check MenuItem.');
            } catch (\LogicException) {
                $this->addToAssertionCount(1);
            }
            try {
                $nonCheck->setChecked(true);
                $this->fail('Expected LogicException from setChecked() on non-check MenuItem.');
            } catch (\LogicException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertFalse($check->checked());
        $this->assertSame($check, $check->setChecked(true));
        $this->assertTrue($check->checked());
        $this->assertSame($check, $check->setChecked(false));
        $this->assertFalse($check->checked());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testMenuAndItemRejectInvalidUtf8AndEmbeddedNul(): void
    {
        foreach (["\xFF", "File\0Hidden"] as $bad) {
            try {
                new Menu($bad);
                $this->fail('Expected InvalidArgumentException from Menu::__construct().');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $menu = new Menu('File');
        foreach (["\xFF", "Open\0Hidden"] as $bad) {
            try {
                $menu->appendItem($bad);
                $this->fail('Expected InvalidArgumentException from Menu::appendItem().');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
            try {
                $menu->appendCheckItem($bad);
                $this->fail('Expected InvalidArgumentException from Menu::appendCheckItem().');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
