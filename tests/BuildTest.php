<?php

declare(strict_types=1);

namespace Libui\Tests;

use Libui\Box;
use Libui\Build;
use Libui\Entry;
use Libui\Form;
use Libui\Group;
use Libui\Label;
use Libui\MultilineEntry;
use Libui\Tab;
use Libui\Window;

/**
 * Construction-correctness tests for the declarative Build facade (headless).
 */
final class BuildTest extends LibuiTestCase
{
    public function testVboxReturnsBoxWithChildren(): void
    {
        $box = Build::vbox(new Label('a'), new Label('b'));

        $this->assertInstanceOf(Box::class, $box);
        $this->assertFalse(\FFI::isNull($box->handle()));
        $this->assertSame(2, $box->numChildren());
    }

    public function testHboxReturnsBoxWithChildren(): void
    {
        $box = Build::hbox(new Label('a'), new Label('b'), new Label('c'));

        $this->assertInstanceOf(Box::class, $box);
        $this->assertFalse(\FFI::isNull($box->handle()));
        $this->assertSame(3, $box->numChildren());
    }

    public function testStretchyChildIsAcceptedViaWrapper(): void
    {
        $box = Build::vbox(new Label('a'), Build::stretchy(new Label('b')));

        $this->assertSame(2, $box->numChildren());
    }

    public function testStretchyReturnsInternalMarkerConsumedByFill(): void
    {
        // White-box guard: stretchy()'s opaque marker must stay in sync with
        // what fill() consumes. Not a public contract — see Build::stretchy().
        $label = new Label('a');
        $wrapped = Build::stretchy($label);

        $this->assertSame(['stretchy' => true, 'control' => $label], $wrapped);
    }

    public function testFormReturnsFormWithFields(): void
    {
        $form = Build::form(['Name' => new Entry()]);

        $this->assertInstanceOf(Form::class, $form);
        $this->assertFalse(\FFI::isNull($form->handle()));
        $this->assertSame(1, $form->numChildren());
    }

    public function testFormWithMultipleFields(): void
    {
        $form = Build::form([
            'Name' => new Entry(),
            'Email' => new Entry(),
        ]);

        $this->assertSame(2, $form->numChildren());
        $this->assertTrue($form->padded());
    }

    public function testFormAcceptsStretchyFields(): void
    {
        $name = new Entry()->setText('Ada');
        $notes = new MultilineEntry()->setText('Hello');
        $form = Build::form([
            'Name' => $name,
            'Notes' => Build::stretchy($notes),
        ]);

        $this->assertSame(2, $form->numChildren());
        $this->assertSame(['Name' => 'Ada', 'Notes' => 'Hello'], $form->values());
    }

    public function testGroupConstructorMarginedOption(): void
    {
        $plain = new Group('Plain');
        $this->assertFalse($plain->margined());

        $margined = new Group('Margined', margined: true);
        $this->assertTrue($margined->margined());
    }

    public function testGroupReturnsMarginedGroupWithChild(): void
    {
        $group = Build::group('Details', new Label('content'));

        $this->assertInstanceOf(Group::class, $group);
        $this->assertSame('Details', $group->title());
        $this->assertTrue($group->margined());
    }

    public function testGroupMarginedCanBeDisabled(): void
    {
        $group = Build::group('Details', new Label('content'), margined: false);

        $this->assertFalse($group->margined());
    }

    public function testTabsReturnsMarginedTabByDefault(): void
    {
        $tab = Build::tabs([
            'One' => new Label('1'),
            'Two' => new Label('2'),
        ]);

        $this->assertInstanceOf(Tab::class, $tab);
        $this->assertSame(2, $tab->numPages());
        $this->assertTrue($tab->margined(0));
        $this->assertTrue($tab->margined(1));
    }

    public function testTabsMarginedCanBeDisabled(): void
    {
        $tab = Build::tabs([
            'One' => new Label('1'),
            'Two' => new Label('2'),
        ], margined: false);

        $this->assertSame(2, $tab->numPages());
        $this->assertFalse($tab->margined(0));
        $this->assertFalse($tab->margined(1));
    }

    public function testWindowReturnsWindowWithChild(): void
    {
        $box = Build::vbox(new Label('a'));
        $window = Build::window('T', 640, 480, $box);

        $this->assertInstanceOf(Window::class, $window);
        $this->assertFalse(\FFI::isNull($window->handle()));
        $this->assertTrue($window->margined());
    }

    public function testWindowMarginedCanBeDisabled(): void
    {
        $window = Build::window('T', 320, 240, new Label('a'), false);

        $this->assertFalse(\FFI::isNull($window->handle()));
        $this->assertFalse($window->margined());
    }

    public function testWindowAcceptsHasMenubarOption(): void
    {
        $window = Build::window('T', 320, 240, new Label('a'), margined: true, hasMenubar: true);

        $this->assertInstanceOf(Window::class, $window);
        $this->assertFalse(\FFI::isNull($window->handle()));
        $this->assertTrue($window->margined());
    }

    public function testEmptyCollectionsBuildValidContainers(): void
    {
        $vbox = Build::vbox();
        $this->assertInstanceOf(Box::class, $vbox);
        $this->assertFalse(\FFI::isNull($vbox->handle()));
        $this->assertSame(0, $vbox->numChildren());
        $this->assertTrue($vbox->padded());

        $hbox = Build::hbox();
        $this->assertInstanceOf(Box::class, $hbox);
        $this->assertFalse(\FFI::isNull($hbox->handle()));
        $this->assertSame(0, $hbox->numChildren());
        $this->assertTrue($hbox->padded());

        $form = Build::form([]);
        $this->assertInstanceOf(Form::class, $form);
        $this->assertFalse(\FFI::isNull($form->handle()));
        $this->assertSame(0, $form->numChildren());
        $this->assertTrue($form->padded());
        $this->assertSame([], $form->values());

        $tabs = Build::tabs([]);
        $this->assertInstanceOf(Tab::class, $tabs);
        $this->assertFalse(\FFI::isNull($tabs->handle()));
        $this->assertSame(0, $tabs->numPages());
    }
}
