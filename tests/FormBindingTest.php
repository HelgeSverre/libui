<?php

declare(strict_types=1);

namespace Libui\Tests;

use Libui\Checkbox;
use Libui\Color;
use Libui\ColorButton;
use Libui\Combobox;
use Libui\DateTimePicker;
use Libui\EditableCombobox;
use Libui\Entry;
use Libui\Form;
use Libui\HasValue;
use Libui\MultilineEntry;
use Libui\RadioButtons;
use Libui\Slider;
use Libui\Spinbox;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The HasValue interface across input widgets and Form's bulk values()/setValues()
 * binding (keyed by field label).
 */
final class FormBindingTest extends LibuiTestCase
{
    public function testInputWidgetsImplementHasValue(): void
    {
        $this->assertInstanceOf(HasValue::class, new Entry());
        $this->assertInstanceOf(HasValue::class, new MultilineEntry());
        $this->assertInstanceOf(HasValue::class, new EditableCombobox());
        $this->assertInstanceOf(HasValue::class, new Checkbox('x'));
        $this->assertInstanceOf(HasValue::class, new Spinbox(0, 100));
        $this->assertInstanceOf(HasValue::class, new Slider(0, 100));
        $this->assertInstanceOf(HasValue::class, new Combobox());
        $this->assertInstanceOf(HasValue::class, new RadioButtons());
        $this->assertInstanceOf(HasValue::class, new ColorButton());
        $this->assertInstanceOf(HasValue::class, new DateTimePicker());
    }

    public function testEntryValueRoundTrip(): void
    {
        $entry = new Entry();
        $entry->setValue('hello');
        $this->assertSame('hello', $entry->value());
    }

    public function testMultilineEntryValueRoundTrip(): void
    {
        $entry = new MultilineEntry();
        $this->assertSame($entry, $entry->setValue("line 1\nline 2"));
        $this->assertSame("line 1\nline 2", $entry->value());
    }

    public function testEditableComboboxValueRoundTrip(): void
    {
        $combo = new EditableCombobox();
        $combo->append('Preset');
        $this->assertSame($combo, $combo->setValue('Custom text'));
        $this->assertSame('Custom text', $combo->value());
    }

    public function testComboboxValueRoundTrip(): void
    {
        $combo = new Combobox();
        $combo->append('Alpha')->append('Beta');
        $this->assertSame($combo, $combo->setValue(1));
        $this->assertSame(1, $combo->value());
    }

    public function testRadioButtonsValueRoundTrip(): void
    {
        $radio = new RadioButtons();
        $radio->append('First')->append('Second');
        $this->assertSame($radio, $radio->setValue(1));
        $this->assertSame(1, $radio->value());
    }

    public function testColorButtonValueRoundTripWithColorAndArrays(): void
    {
        $button = new ColorButton();

        $this->assertSame($button, $button->setValue(Color::rgba(0.25, 0.5, 0.75, 0.8)));
        $color = $button->value();
        $this->assertEqualsWithDelta(0.25, $color->r, 0.01);
        $this->assertEqualsWithDelta(0.5, $color->g, 0.01);
        $this->assertEqualsWithDelta(0.75, $color->b, 0.01);
        $this->assertEqualsWithDelta(0.8, $color->a, 0.01);

        $button->setValue([0.1, 0.2, 0.3]);
        $rgb = $button->value();
        $this->assertEqualsWithDelta(0.1, $rgb->r, 0.01);
        $this->assertEqualsWithDelta(0.2, $rgb->g, 0.01);
        $this->assertEqualsWithDelta(0.3, $rgb->b, 0.01);
        $this->assertEqualsWithDelta(1.0, $rgb->a, 0.01);

        $button->setValue([0.4, 0.6, 0.8, 0.5]);
        $rgba = $button->value();
        $this->assertEqualsWithDelta(0.4, $rgba->r, 0.01);
        $this->assertEqualsWithDelta(0.6, $rgba->g, 0.01);
        $this->assertEqualsWithDelta(0.8, $rgba->b, 0.01);
        $this->assertEqualsWithDelta(0.5, $rgba->a, 0.01);
    }

    public function testCheckboxAndSpinboxCoerceValues(): void
    {
        $check = new Checkbox('on');
        $check->setValue(true);
        $this->assertTrue($check->value());

        $spin = new Spinbox(0, 100);
        $spin->setValue(42);
        $this->assertSame(42, $spin->value());
    }

    public function testFormBulkSetAndGetValuesByLabel(): void
    {
        $name = new Entry();
        $agree = new Checkbox('I agree');
        $age = new Spinbox(0, 120);

        $form = new Form();
        $form
            ->append('Name', $name)
            ->append('Agree', $agree)
            ->append('Age', $age);

        $form->setValues(['Name' => 'Ada', 'Agree' => true, 'Age' => 36]);

        $this->assertSame(
            ['Name' => 'Ada', 'Agree' => true, 'Age' => 36],
            $form->values(),
        );
    }

    public function testSetValuesIgnoresUnknownLabels(): void
    {
        $form = new Form();
        $form->append('Name', new Entry());

        $form->setValues(['Name' => 'Bob', 'Nonexistent' => 'x']); // must not throw

        $this->assertSame(['Name' => 'Bob'], $form->values());
    }

    public function testDateTimePickerHasValueWithDateTimeInterface(): void
    {
        $picker = new DateTimePicker();
        $when = new \DateTimeImmutable('2025-06-15 14:30:45');

        $this->assertSame($picker, $picker->setValue($when));
        $this->assertSame('2025-06-15 14:30:45', $picker->value()->format('Y-m-d H:i:s'));
    }

    public function testDateTimePickerSetValueAcceptsString(): void
    {
        $picker = new DateTimePicker();
        $picker->setValue('2026-03-20 09:15:30');

        $this->assertSame('2026-03-20 09:15:30', $picker->value()->format('Y-m-d H:i:s'));
    }

    public function testDateTimePickerSetValueAcceptsMutableDateTime(): void
    {
        $picker = new DateTimePicker();
        $when = new \DateTime('2025-11-05 08:20:10');

        $this->assertSame($picker, $picker->setValue($when));
        $this->assertInstanceOf(\DateTimeImmutable::class, $picker->value());
        $this->assertSame('2025-11-05 08:20:10', $picker->value()->format('Y-m-d H:i:s'));
    }

    public function testDateTimePickerSetValueAcceptsLeapDayEndOfDay(): void
    {
        $picker = new DateTimePicker();
        $picker->setValue('2024-02-29 23:59:59');

        $this->assertSame('2024-02-29 23:59:59', $picker->value()->format('Y-m-d H:i:s'));
    }

    public function testDateTimePickerSetValueEmptyStringParsesAsNow(): void
    {
        $picker = new DateTimePicker();
        $before = new \DateTimeImmutable('-2 seconds');
        $picker->setValue('');
        $after = new \DateTimeImmutable('+2 seconds');
        $actual = $picker->value();

        $this->assertGreaterThanOrEqual($before->getTimestamp(), $actual->getTimestamp());
        $this->assertLessThanOrEqual($after->getTimestamp(), $actual->getTimestamp());
    }

    public function testDateTimePickerDateOnlyAndTimeOnlyRoundTrip(): void
    {
        $dateOnly = DateTimePicker::dateOnly();
        $dateOnly->setValue('2024-02-29 12:34:56');
        $this->assertSame('2024-02-29', $dateOnly->value()->format('Y-m-d'));

        $timeOnly = DateTimePicker::timeOnly();
        $timeOnly->setValue('2024-02-29 16:45:30');
        $this->assertSame('16:45:30', $timeOnly->value()->format('H:i:s'));
    }

    /** @return iterable<string, array{mixed}> */
    public static function invalidDateTimeValues(): iterable
    {
        yield 'int' => [12345];
        yield 'null' => [null];
        yield 'bool' => [true];
        yield 'array' => [['2025-06-15']];
    }

    #[DataProvider('invalidDateTimeValues')]
    public function testDateTimePickerSetValueRejectsNonDateValue(mixed $invalid): void
    {
        $picker = new DateTimePicker();

        $this->expectException(\InvalidArgumentException::class);
        $picker->setValue($invalid);
    }

    public function testDateTimePickerSetValueRejectsMalformedString(): void
    {
        $picker = new DateTimePicker();

        $this->expectException(\InvalidArgumentException::class);
        $picker->setValue('not-a-valid-date-xyz');
    }

    public function testFormBulkBindingSupportsDateTimePicker(): void
    {
        $form = new Form();
        $picker = new DateTimePicker();
        $form->append('When', $picker);

        $form->setValues(['When' => '2025-07-04 12:00:00']);

        $values = $form->values();
        $this->assertInstanceOf(\DateTimeImmutable::class, $values['When']);
        $this->assertSame('2025-07-04 12:00:00', $values['When']->format('Y-m-d H:i:s'));
    }
}
