<?php

declare(strict_types=1);

namespace Libui\Tests;

use Libui\Color;
use Libui\Ffi;
use Libui\Generated\Enum\AttributeType;
use Libui\Generated\Enum\DrawTextAlign;
use Libui\Generated\Enum\TextItalic;
use Libui\Generated\Enum\TextStretch;
use Libui\Generated\Enum\TextWeight;
use Libui\Generated\Enum\Underline;
use Libui\Generated\Enum\UnderlineColor;
use Libui\Text\Attribute;
use Libui\Text\AttributedString;
use Libui\Text\FontDescriptor;
use Libui\Text\OpenTypeFeatures;
use Libui\Text\RichText;
use Libui\Text\TextLayout;
use Libui\Text\TextStyle;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for the text subsystem (AttributedString, Attribute, FontDescriptor, TextLayout).
 * These classes are used for rich text rendering with custom attributes.
 */
final class TextTest extends LibuiTestCase
{
    // ========================================================================
    // ATTRIBUTED STRING TESTS
    // ========================================================================

    public function testAttributedStringConstructsEmpty(): void
    {
        $str = new AttributedString('');
        $this->assertInstanceOf(AttributedString::class, $str);
    }

    public function testAttributedStringConstructsWithText(): void
    {
        $str = new AttributedString('Hello World');
        $this->assertInstanceOf(AttributedString::class, $str);
    }

    public function testAttributedStringHandle(): void
    {
        $str = new AttributedString('Test');
        $handle = $str->handle();

        $this->assertInstanceOf(\FFI\CData::class, $handle);
        $this->assertFalse(\FFI::isNull($handle));
    }

    public function testAttributedStringLength(): void
    {
        $str = new AttributedString('Hello');
        $this->assertSame(5, $str->length());
    }

    public function testAttributedStringLengthEmpty(): void
    {
        $str = new AttributedString('');
        $this->assertSame(0, $str->length());
    }

    public function testAttributedStringAppend(): void
    {
        $str = new AttributedString('Hello');
        $str->append(' World');

        $this->assertSame(11, $str->length());
    }

    public function testAttributedStringInsert(): void
    {
        $str = new AttributedString('Hello World');
        $str->insert(' Beautiful ', 6);

        $this->assertSame(22, $str->length());
    }

    public function testAttributedStringDelete(): void
    {
        $str = new AttributedString('Hello World');
        $str->delete(5, 11); // Delete " World" (positions 5-11)

        $this->assertSame(5, $str->length());
    }

    public function testAttributedStringSetAttribute(): void
    {
        $str = new AttributedString('Hello World');
        $attr = Attribute::color(Color::black());

        $result = $str->setAttribute($attr, 0, 5);

        $this->assertSame($str, $result);
    }

    public function testAttributedStringFree(): void
    {
        $str = new AttributedString('Test');
        $str->free();

        $this->expectException(\LogicException::class);
        $str->handle();
    }

    public function testAttributedStringFreeIsIdempotent(): void
    {
        $str = new AttributedString('Test');
        $str->free();
        $str->free(); // must be a no-op, not a double uiFreeAttributedString abort

        $this->expectException(\LogicException::class);
        $str->handle();
    }

    public function testTextLayoutOutlivesItsSourceStringScope(): void
    {
        // The source AttributedString's only local reference is dropped inside the
        // closure. TextLayout must RETAIN it — otherwise AttributedString::__destruct
        // frees the string while the layout still points at it (use-after-free).
        $layout = (static function (): TextLayout {
            $string = new AttributedString('Hello world');
            return new TextLayout($string, new FontDescriptor(), 200.0);
        })();
        gc_collect_cycles();

        $extents = $layout->extents();

        $this->assertCount(2, $extents);
        $this->assertGreaterThan(0.0, $extents[0]); // measured a real, non-garbage width
    }

    // ========================================================================
    // ATTRIBUTE TESTS
    // ========================================================================

    public function testAttributeConstructorIsPrivateAndLegacyMethodsRemoved(): void
    {
        $ref = new \ReflectionClass(Attribute::class);
        $this->assertTrue($ref->getConstructor()?->isPrivate());
        $this->assertFalse($ref->hasMethod('getStart'));
        $this->assertFalse($ref->hasMethod('getEnd'));
        $this->assertFalse($ref->hasMethod('fromColor'));
        $this->assertFalse($ref->hasMethod('backgroundFromColor'));

        $setAttr = new \ReflectionMethod(AttributedString::class, 'setAttribute');
        $this->assertCount(3, $setAttr->getParameters());
        $this->assertFalse($setAttr->getParameters()[1]->isOptional());
        $this->assertFalse($setAttr->getParameters()[2]->isOptional());
    }

    public function testAttributeHandle(): void
    {
        $attr = Attribute::weight(TextWeight::Normal);
        $handle = $attr->handle();

        $this->assertInstanceOf(\FFI\CData::class, $handle);
        $this->assertFalse(\FFI::isNull($handle));
    }

    public function testAttributeWithColor(): void
    {
        // Color attributes use RGBA values
        $attr = Attribute::color(1.0, 0.5, 0.25, 1.0);
        $this->assertInstanceOf(Attribute::class, $attr);
        $this->assertFalse(\FFI::isNull($attr->handle()));
    }

    public function testAttributeRgbFactory(): void
    {
        $attr = Attribute::rgb(0x80_4020, 0.5);
        $this->assertInstanceOf(Attribute::class, $attr);
        $this->assertFalse(\FFI::isNull($attr->handle()));
    }

    public function testAttributeWithBackgroundColor(): void
    {
        $attr = Attribute::background(0.0, 1.0, 0.0, 1.0);
        $this->assertInstanceOf(Attribute::class, $attr);
        $this->assertFalse(\FFI::isNull($attr->handle()));
    }

    public function testAttributeWithUnderline(): void
    {
        $attr = Attribute::underline(Underline::Single);
        $this->assertInstanceOf(Attribute::class, $attr);
        $this->assertFalse(\FFI::isNull($attr->handle()));
    }

    public function testAttributeWithUnderlineColor(): void
    {
        $attr = Attribute::underlineColor(UnderlineColor::Custom);
        $this->assertInstanceOf(Attribute::class, $attr);
        $this->assertFalse(\FFI::isNull($attr->handle()));
    }

    public function testAttributeWithWeight(): void
    {
        $attr = Attribute::weight(TextWeight::Bold);
        $this->assertInstanceOf(Attribute::class, $attr);
        $this->assertFalse(\FFI::isNull($attr->handle()));
    }

    public function testAttributeWithItalic(): void
    {
        $attr = Attribute::italic(TextItalic::Italic);
        $this->assertInstanceOf(Attribute::class, $attr);
        $this->assertFalse(\FFI::isNull($attr->handle()));
    }

    public function testAttributeWithStretch(): void
    {
        $attr = Attribute::stretch(TextStretch::Expanded);
        $this->assertInstanceOf(Attribute::class, $attr);
        $this->assertFalse(\FFI::isNull($attr->handle()));
    }

    public function testTextStyleBuildsStretchAttribute(): void
    {
        $style = new TextStyle(stretch: TextStretch::Expanded);

        $attributes = $style->attributes();

        $this->assertCount(1, $attributes);
        $this->assertInstanceOf(Attribute::class, $attributes[0]);
    }

    public function testAttributeWithFontFamily(): void
    {
        $attr = Attribute::family('Arial');
        $this->assertInstanceOf(Attribute::class, $attr);
        $this->assertFalse(\FFI::isNull($attr->handle()));
    }

    public function testAttributeWithFontSize(): void
    {
        $attr = Attribute::size(14.0);
        $this->assertInstanceOf(Attribute::class, $attr);
        $this->assertFalse(\FFI::isNull($attr->handle()));
    }

    public function testAttributeFree(): void
    {
        $attr = Attribute::weight(TextWeight::Bold);
        $attr->free();

        $this->expectException(\LogicException::class);
        $attr->handle();
    }

    // ========================================================================
    // FONT DESCRIPTOR TESTS
    // ========================================================================

    public function testFontDescriptorConstructs(): void
    {
        $font = new FontDescriptor();
        $this->assertInstanceOf(FontDescriptor::class, $font);
    }

    public function testFontDescriptorToCDataIsInternalAndLegacyMethodsRemoved(): void
    {
        $font = new FontDescriptor();
        $cdata = $font->toCData();

        $this->assertInstanceOf(\FFI\CData::class, $cdata);
        $this->assertFalse(\FFI::isNull($cdata));

        $ref = new \ReflectionClass(FontDescriptor::class);
        $this->assertFalse($ref->hasMethod('addr'));
        $this->assertFalse($ref->hasMethod('handle'));
        $this->assertFalse($ref->hasMethod('free'));

        $doc = $ref->getMethod('toCData')->getDocComment();
        $this->assertIsString($doc);
        $this->assertStringContainsString('@internal', $doc);
    }

    public function testFontDescriptorWithAllOptions(): void
    {
        $font = new FontDescriptor(
            family: 'Arial',
            size: 14.0,
            weight: TextWeight::Bold,
            italic: TextItalic::Italic,
            stretch: TextStretch::Expanded,
        );

        $this->assertInstanceOf(FontDescriptor::class, $font);
    }

    public function testFontDescriptorGettersReadBackTheStruct(): void
    {
        $font = new FontDescriptor('Helvetica', 18.0, TextWeight::Bold, TextItalic::Italic, TextStretch::Expanded);

        $this->assertSame('Helvetica', $font->family());
        $this->assertSame(18.0, $font->size());
        $this->assertSame(TextWeight::Bold, $font->weight());
        $this->assertSame(TextItalic::Italic, $font->italic());
        $this->assertSame(TextStretch::Expanded, $font->stretch());
    }

    public function testFontDescriptorFromCDataRoundTrips(): void
    {
        $original = new FontDescriptor('Courier', 12.0, weight: TextWeight::Medium);
        $copy = FontDescriptor::fromCData($original->toCData());

        $this->assertSame('Courier', $copy->family());
        $this->assertSame(12.0, $copy->size());
        $this->assertSame(TextWeight::Medium, $copy->weight());
    }

    public function testFontDescriptorSetFamily(): void
    {
        $font = new FontDescriptor();
        $result = $font->setFamily('Helvetica');

        $this->assertSame($font, $result);
    }

    public function testFontDescriptorSetSize(): void
    {
        $font = new FontDescriptor();
        $result = $font->setSize(16.0);

        $this->assertSame($font, $result);
    }

    public function testFontDescriptorSetWeight(): void
    {
        $font = new FontDescriptor();
        $result = $font->setWeight(TextWeight::Bold);

        $this->assertSame($font, $result);
    }

    public function testFontDescriptorSetItalic(): void
    {
        $font = new FontDescriptor();
        $result = $font->setItalic(TextItalic::Italic);

        $this->assertSame($font, $result);
    }

    public function testFontDescriptorSetStretch(): void
    {
        $font = new FontDescriptor();
        $result = $font->setStretch(TextStretch::Condensed);

        $this->assertSame($font, $result);
    }

    // ========================================================================
    // TEXT LAYOUT TESTS
    // ========================================================================

    public function testTextLayoutConstructs(): void
    {
        $str = new AttributedString('Hello');
        $layout = new TextLayout($str);

        $this->assertInstanceOf(TextLayout::class, $layout);
    }

    public function testTextLayoutHandle(): void
    {
        $str = new AttributedString('Test');
        $layout = new TextLayout($str);
        $handle = $layout->handle();

        $this->assertInstanceOf(\FFI\CData::class, $handle);
        $this->assertFalse(\FFI::isNull($handle));
    }

    public function testTextLayoutSetWidth(): void
    {
        $str = new AttributedString('Hello World');
        $layout = new TextLayout($str);
        $result = $layout->setWidth(100.0);

        $this->assertSame($layout, $result);
    }

    public function testTextLayoutWidth(): void
    {
        $str = new AttributedString('Hello World');
        $layout = new TextLayout($str);
        $layout->setWidth(200.0);

        $this->assertSame(200.0, $layout->width());
    }

    public function testTextLayoutHeight(): void
    {
        $str = new AttributedString('Hello World');
        $layout = new TextLayout($str);

        $this->assertGreaterThan(0.0, $layout->height());
    }

    public function testTextLayoutExtents(): void
    {
        $str = new AttributedString('Hello World');
        $layout = new TextLayout($str);

        $extents = $layout->extents();
        $this->assertCount(2, $extents);
        $this->assertGreaterThan(0.0, $extents[0]);
        $this->assertGreaterThan(0.0, $extents[1]);
    }

    public function testTextLayoutFree(): void
    {
        $str = new AttributedString('Test');
        $layout = new TextLayout($str);
        $layout->free();

        $this->assertTrue($layout->isFreed());
    }

    // ========================================================================
    // INTEGRATION TESTS
    // ========================================================================

    public function testAttributedStringWithMultipleAttributes(): void
    {
        $str = new AttributedString('Hello World');

        // Add color attribute for "Hello"
        $str->setAttribute(Attribute::color(1.0, 0.0, 0.0, 1.0), 0, 5);

        // Add weight attribute for "World"
        $str->setAttribute(Attribute::weight(TextWeight::Bold), 6, 11);

        // Add italic attribute for the whole string
        $str->setAttribute(Attribute::italic(TextItalic::Italic), 0, 11);

        $this->assertSame(11, $str->length());
    }

    public function testAttributedStringWithFontAttributes(): void
    {
        $str = new AttributedString('Styled Text');

        // Set font family
        $str->setAttribute(Attribute::family('Arial'), 0, 11);

        // Set font size
        $str->setAttribute(Attribute::size(16.0), 0, 11);

        // Set font weight
        $str->setAttribute(Attribute::weight(TextWeight::Bold), 0, 11);

        $this->assertSame(11, $str->length());
    }

    public function testAttributedStringWithUnderline(): void
    {
        $str = new AttributedString('Underlined Text');

        $str->setAttribute(Attribute::underline(Underline::Single), 0, 15);
        $str->setAttribute(Attribute::underlineColor(UnderlineColor::Custom), 0, 15);

        $this->assertSame(15, $str->length());
    }

    public function testTextLayoutWithFontDescriptor(): void
    {
        $str = new AttributedString('Hello World');
        $layout = new TextLayout($str);

        $font = new FontDescriptor();
        $font->setFamily('Arial');
        $font->setSize(14.0);

        $layout->setFont($font);

        $this->assertInstanceOf(TextLayout::class, $layout);
    }

    public function testTextLayoutChaining(): void
    {
        $str = new AttributedString('Hello');
        $layout = new TextLayout($str);

        $result = $layout->setWidth(100.0);

        $this->assertSame($layout, $result);
    }

    public function testFontDescriptorChaining(): void
    {
        $font = new FontDescriptor();

        $result = $font
            ->setFamily('Arial')
            ->setSize(14.0)
            ->setWeight(TextWeight::Bold)
            ->setItalic(TextItalic::Italic);

        $this->assertSame($font, $result);
    }

    // ========================================================================
    // ENUM COVERAGE FOR TEXT
    // ========================================================================

    public function testTextWeightValues(): void
    {
        $this->assertSame(0, TextWeight::Minimum->value);
        $this->assertSame(400, TextWeight::Normal->value);
        $this->assertSame(700, TextWeight::Bold->value);
        $this->assertSame(1000, TextWeight::Maximum->value);
    }

    public function testTextItalicValues(): void
    {
        $this->assertSame(0, TextItalic::Normal->value);
        $this->assertSame(1, TextItalic::Oblique->value);
        $this->assertSame(2, TextItalic::Italic->value);
    }

    public function testTextStretchValues(): void
    {
        $this->assertSame(0, TextStretch::UltraCondensed->value);
        $this->assertSame(4, TextStretch::Normal->value);
        $this->assertSame(8, TextStretch::UltraExpanded->value);
    }

    public function testUnderlineValues(): void
    {
        $this->assertSame(0, Underline::None->value);
        $this->assertSame(1, Underline::Single->value);
        $this->assertSame(2, Underline::Double->value);
        $this->assertSame(3, Underline::Suggestion->value);
    }

    public function testUnderlineColorValues(): void
    {
        $this->assertSame(0, UnderlineColor::Custom->value);
        $this->assertSame(1, UnderlineColor::Spelling->value);
        $this->assertSame(2, UnderlineColor::Grammar->value);
        $this->assertSame(3, UnderlineColor::Auxiliary->value);
    }

    // ========================================================================
    // COMPLEX SCENARIOS
    // ========================================================================

    public function testComplexAttributedString(): void
    {
        $str = new AttributedString('Hello Beautiful World');

        // "Hello" in red bold (positions 0-4, length 5)
        $str->setAttribute(Attribute::color(1.0, 0.0, 0.0, 1.0), 0, 5);
        $str->setAttribute(Attribute::weight(TextWeight::Bold), 0, 5);

        // " Beautiful" in green italic (positions 5-14, length 10 including spaces)
        $str->setAttribute(Attribute::color(0.0, 1.0, 0.0, 1.0), 5, 15);
        $str->setAttribute(Attribute::italic(TextItalic::Italic), 5, 15);

        // "World" in blue underlined (positions 15-20, length 5)
        $str->setAttribute(Attribute::color(0.0, 0.0, 1.0, 1.0), 15, 20);
        $str->setAttribute(Attribute::underline(Underline::Single), 15, 20);

        $this->assertSame(21, $str->length());
    }

    public function testAttributedStringManipulation(): void
    {
        $str = new AttributedString('Hello');

        // Append
        $str->append(' World');
        $this->assertSame(11, $str->length());

        // Insert " Beautiful " (11 bytes) at position 6 in "Hello World" (11 bytes)
        // Result: "Hello  Beautiful World" (22 bytes)
        $str->insert(' Beautiful ', 6);
        $this->assertSame(22, $str->length());

        // Delete from position 6 to 17 (the " Beautiful " text)
        // Note: after insert, " Beautiful " is at positions 6-16 (11 bytes)
        $str->delete(6, 17); // Remove " Beautiful "
        $this->assertSame(11, $str->length());
    }

    public function testFontDescriptorFullConfiguration(): void
    {
        $font = new FontDescriptor();

        $font->setFamily('Helvetica');
        $font->setSize(16.0);
        $font->setWeight(TextWeight::SemiBold);
        $font->setItalic(TextItalic::Italic);
        $font->setStretch(TextStretch::Expanded);

        $this->assertInstanceOf(FontDescriptor::class, $font);
    }

    public function testTextLayoutWithWidthConstraint(): void
    {
        $str = new AttributedString('This is a long text that needs wrapping');
        $layout = new TextLayout($str);

        $layout->setWidth(100.0);

        $this->assertSame(100.0, $layout->width());
        $this->assertGreaterThan(0.0, $layout->height());
    }

    // ========================================================================
    // TEXT STYLE
    // ========================================================================

    public function testTextStyleEmptyProducesNoAttributes(): void
    {
        $this->assertSame([], new TextStyle()->attributes());
    }

    public function testTextStyleAcceptsColorObjectsDirectly(): void
    {
        $fg = Color::rgb(0xFF_8000);
        $bg = Color::white();
        $style = new TextStyle(color: $fg, background: $bg);

        $this->assertTrue(new \ReflectionClass(TextStyle::class)->isReadOnly());
        $this->assertSame($fg, $style->color);
        $this->assertSame($bg, $style->background);
    }

    public function testTextStyleCoercesColorArraysToColor(): void
    {
        $style = new TextStyle(color: [0.1, 0.2, 0.3], background: [0.4, 0.5, 0.6, 0.7]);

        $this->assertInstanceOf(Color::class, $style->color);
        $this->assertSame([0.1, 0.2, 0.3, 1.0], $style->color->toArray());
        $this->assertInstanceOf(Color::class, $style->background);
        $this->assertSame([0.4, 0.5, 0.6, 0.7], $style->background->toArray());
    }

    public function testTextStyleWithAcceptsColor(): void
    {
        $green = Color::rgb(0x00_FF00);
        $derived = new TextStyle(color: [0.0, 0.0, 0.0])->with(color: $green);

        $this->assertSame($green, $derived->color);
    }

    public function testTextStyleFontFallsBackToDefaults(): void
    {
        $font = new TextStyle()->font();

        $this->assertInstanceOf(FontDescriptor::class, $font);
        $this->assertFalse(\FFI::isNull($font->toCData()));
    }

    public function testTextStyleEmitsAnAttributePerSetField(): void
    {
        $style = new TextStyle(
            family: 'Arial',
            size: 14.0,
            weight: TextWeight::Bold,
            italic: TextItalic::Italic,
            stretch: TextStretch::Expanded,
            color: [1.0, 0.0, 0.0],
            background: [0.0, 1.0, 0.0, 0.5],
            underline: Underline::Single,
        );

        $attributes = $style->attributes();

        $this->assertCount(8, $attributes);
        foreach ($attributes as $attribute) {
            $this->assertFalse(\FFI::isNull($attribute->handle()));
        }
    }

    public function testTextStyleWithMergesOverridesAndKeepsTheRest(): void
    {
        $base = new TextStyle(family: 'Arial', weight: TextWeight::Bold);
        $derived = $base->with(weight: TextWeight::Normal);

        // family carries over, weight is overridden, original is untouched.
        $this->assertSame('Arial', $derived->family);
        $this->assertSame(TextWeight::Normal, $derived->weight);
        $this->assertSame(TextWeight::Bold, $base->weight);
    }

    // ========================================================================
    // RICH TEXT
    // ========================================================================

    public function testRichTextCreateReturnsInstance(): void
    {
        $this->assertInstanceOf(RichText::class, RichText::create());
    }

    public function testRichTextAppendIsFluentAndGrowsTheString(): void
    {
        $rich = RichText::create();
        $result = $rich->append('Hello', new TextStyle(weight: TextWeight::Bold));

        $this->assertSame($rich, $result);
        $this->assertSame(5, $rich->string()->length());

        $rich->append(' World');
        $this->assertSame(11, $rich->string()->length());
    }

    public function testRichTextLayoutReturnsTextLayout(): void
    {
        $layout = RichText::create()->append('Hello')->layout(200.0);

        $this->assertInstanceOf(TextLayout::class, $layout);
        $layout->free();
    }

    public function testRichTextMeasureReturnsExtents(): void
    {
        $extents = RichText::create()->append('Hello World')->measure(200.0);

        $this->assertCount(2, $extents);
        $this->assertGreaterThan(0.0, $extents[0]);
        $this->assertGreaterThan(0.0, $extents[1]);
    }

    public function testRichTextHeightIsNonNegative(): void
    {
        $height = RichText::create()->append('Hello World')->height(200.0);

        $this->assertGreaterThanOrEqual(0.0, $height);
    }

    // ========================================================================
    // NEW API & REGRESSION TESTS (Items 7-12)
    // ========================================================================

    public function testAttributeUnderlineColorAcceptsCustomColor(): void
    {
        $custom = Color::rgba(0.25, 0.5, 0.75, 0.8);
        $attr = Attribute::underlineColor(UnderlineColor::Custom, $custom);

        $ffi = Ffi::get();
        $u = $ffi->new('uiUnderlineColor[1]');
        $rgba = $ffi->new('double[4]');
        $ffi->uiAttributeUnderlineColor(
            $attr->handle(),
            \FFI::addr($u[0]),
            \FFI::addr($rgba[0]),
            \FFI::addr($rgba[1]),
            \FFI::addr($rgba[2]),
            \FFI::addr($rgba[3]),
        );

        $this->assertSame(UnderlineColor::Custom->value, $u[0]);
        $this->assertEqualsWithDelta(0.25, $rgba[0], 1e-9);
        $this->assertEqualsWithDelta(0.5, $rgba[1], 1e-9);
        $this->assertEqualsWithDelta(0.75, $rgba[2], 1e-9);
        $this->assertEqualsWithDelta(0.8, $rgba[3], 1e-9);

        // One-argument form remains supported for backwards compatibility.
        $spelling = Attribute::underlineColor(UnderlineColor::Spelling);
        $u2 = $ffi->new('uiUnderlineColor[1]');
        $rgba2 = $ffi->new('double[4]');
        $ffi->uiAttributeUnderlineColor(
            $spelling->handle(),
            \FFI::addr($u2[0]),
            \FFI::addr($rgba2[0]),
            \FFI::addr($rgba2[1]),
            \FFI::addr($rgba2[2]),
            \FFI::addr($rgba2[3]),
        );
        $this->assertSame(UnderlineColor::Spelling->value, $u2[0]);
    }

    public function testAttributeFeaturesAppliesToAttributedString(): void
    {
        $features = new OpenTypeFeatures()->add('liga', 1);
        $attr = Attribute::features($features);

        $str = new AttributedString();
        $str->append('office', $attr);

        $this->assertSame('office', $str->text());
    }

    public function testAttributedStringDeleteAndText(): void
    {
        $ref = new \ReflectionClass(AttributedString::class);
        $this->assertFalse($ref->hasMethod('delete_'));
        $this->assertFalse($ref->hasMethod('len'));

        $str = new AttributedString('Hello World');
        $this->assertSame('Hello World', $str->text());

        $result = $str->delete(5, 11);
        $this->assertSame($str, $result);
        $this->assertSame('Hello', $str->text());
        $this->assertSame(5, $str->length());

        // Unicode round-trip.
        $str->append(' 😀!');
        $this->assertSame('Hello 😀!', $str->text());
        $str->delete(6, 10);
        $this->assertSame('Hello !', $str->text());
    }

    public function testTextLayoutAlignAndFontGettersAndSetAlign(): void
    {
        $font1 = new FontDescriptor('Arial', 12.0);
        $font2 = new FontDescriptor('Helvetica', 20.0);
        $layout = new TextLayout(new AttributedString('Alignment test'), $font1, 200.0, DrawTextAlign::Center);

        $this->assertSame(DrawTextAlign::Center, $layout->align());
        $this->assertSame($font1, $layout->font());

        $this->assertSame($layout, $layout->setAlign(DrawTextAlign::Right));
        $this->assertSame(DrawTextAlign::Right, $layout->align());

        $layout->setFont($font2);
        $this->assertSame($font2, $layout->font());
        $this->assertGreaterThan(0.0, $layout->extents()[0]);

        $this->assertFalse(new \ReflectionClass(TextLayout::class)->hasMethod('extentsCData'));

        $layout->free();
        $this->expectException(\LogicException::class);
        $layout->setAlign(DrawTextAlign::Left);
    }

    public function testFontDescriptorCloneDoesNotAliasCData(): void
    {
        $original = new FontDescriptor('Courier', 14.0, TextWeight::Bold, TextItalic::Italic, TextStretch::Expanded);
        $copy = clone $original;

        $this->assertSame('Courier', $copy->family());
        $this->assertSame(14.0, $copy->size());
        $this->assertSame(TextWeight::Bold, $copy->weight());
        $this->assertSame(TextItalic::Italic, $copy->italic());
        $this->assertSame(TextStretch::Expanded, $copy->stretch());

        // Mutate every property on the clone; original must stay untouched.
        $copy
            ->setFamily('Helvetica')
            ->setSize(24.0)
            ->setWeight(TextWeight::Light)
            ->setItalic(TextItalic::Normal)
            ->setStretch(TextStretch::Condensed);

        $this->assertSame('Courier', $original->family());
        $this->assertSame(14.0, $original->size());
        $this->assertSame(TextWeight::Bold, $original->weight());
        $this->assertSame(TextItalic::Italic, $original->italic());
        $this->assertSame(TextStretch::Expanded, $original->stretch());

        $this->assertSame('Helvetica', $copy->family());
        $this->assertSame(24.0, $copy->size());
        $this->assertSame(TextWeight::Light, $copy->weight());
        $this->assertSame(TextItalic::Normal, $copy->italic());
        $this->assertSame(TextStretch::Condensed, $copy->stretch());
    }

    public function testFontDescriptorSystemDefaultReturnsValidFont(): void
    {
        $font = FontDescriptor::systemDefault();

        $this->assertNotSame('', $font->family());
        $this->assertGreaterThan(0.0, $font->size());
    }

    public function testTextStyleMergeAndTypedColorProperties(): void
    {
        $ref = new \ReflectionClass(TextStyle::class);
        $this->assertTrue($ref->isReadOnly());
        $this->assertFalse($ref->hasMethod('colorValue'));
        $this->assertFalse($ref->hasMethod('backgroundValue'));

        $empty = new TextStyle();
        $this->assertNull($empty->color);
        $this->assertNull($empty->background);

        $base = new TextStyle(
            family: 'Helvetica',
            size: 14.0,
            weight: TextWeight::Normal,
            color: Color::rgb(0x11_2233),
            background: Color::rgb(0xFF_FFEE),
            underline: Underline::Single,
        );

        $this->assertInstanceOf(Color::class, $base->color);
        $this->assertInstanceOf(Color::class, $base->background);
        $this->assertSame(0x11_2233, $base->color->toHex());
        $this->assertSame(0xFF_FFEE, $base->background->toHex());

        $override = new TextStyle(weight: TextWeight::Bold, italic: TextItalic::Italic);
        $merged = $base->merge($override);

        $this->assertSame('Helvetica', $merged->family);
        $this->assertSame(14.0, $merged->size);
        $this->assertSame(TextWeight::Bold, $merged->weight);
        $this->assertSame(TextItalic::Italic, $merged->italic);
        $this->assertSame($base->color, $merged->color);
        $this->assertSame($base->background, $merged->background);
        $this->assertSame(Underline::Single, $merged->underline);

        // Original styles are untouched.
        $this->assertSame(TextWeight::Normal, $base->weight);
        $this->assertNull($override->color);
    }

    public function testRichTextAppendMergesPartialStyleOntoDefaultStyle(): void
    {
        $defaultColor = Color::rgba(0.2, 0.4, 0.6, 1.0);
        $defaultBg = Color::rgba(0.9, 0.8, 0.7, 1.0);
        $default = new TextStyle(
            family: 'Helvetica',
            size: 16.0,
            color: $defaultColor,
            background: $defaultBg,
            underline: Underline::Single,
        );

        $rich = RichText::create($default)
            ->append('base ')
            ->append('bold', new TextStyle(weight: TextWeight::Bold));

        $this->assertSame('base bold', $rich->string()->text());

        // Inspect native attributes applied to the second span ("bold", bytes 5..9):
        // default color, background, and underline must all be preserved alongside Bold.
        $ffi = Ffi::get();
        $spanTypes = [];
        $callback = static function ($s, $attr, int $start, int $end, $data) use ($ffi, &$spanTypes): int {
            if ($start <= 5 && $end >= 9) {
                $spanTypes[] = $ffi->uiAttributeGetType($attr);
            }

            return 0; // uiForEachContinue
        };
        /** @var callable(mixed, callable, mixed): void $forEach */
        $forEach = [$ffi, 'uiAttributedStringForEachAttribute'];
        $forEach($rich->string()->handle(), $callback, null);

        $this->assertContains(AttributeType::Color->value, $spanTypes);
        $this->assertContains(AttributeType::Background->value, $spanTypes);
        $this->assertContains(AttributeType::Underline->value, $spanTypes);
        $this->assertContains(AttributeType::Weight->value, $spanTypes);
    }

    public function testAttributeColorAndBackgroundAcceptColorDirectly(): void
    {
        $ffi = Ffi::get();

        $fgColor = Color::rgba(0.2, 0.4, 0.6, 0.8);
        $fg = Attribute::color($fgColor);
        $this->assertSame(AttributeType::Color->value, $ffi->uiAttributeGetType($fg->handle()));

        $rgba = $ffi->new('double[4]');
        $ffi->uiAttributeColor(
            $fg->handle(),
            \FFI::addr($rgba[0]),
            \FFI::addr($rgba[1]),
            \FFI::addr($rgba[2]),
            \FFI::addr($rgba[3]),
        );
        $this->assertEqualsWithDelta(0.2, $rgba[0], 1e-9);
        $this->assertEqualsWithDelta(0.4, $rgba[1], 1e-9);
        $this->assertEqualsWithDelta(0.6, $rgba[2], 1e-9);
        $this->assertEqualsWithDelta(0.8, $rgba[3], 1e-9);

        $bgColor = Color::rgba(0.9, 0.7, 0.5, 0.25);
        $bg = Attribute::background($bgColor);
        $this->assertSame(AttributeType::Background->value, $ffi->uiAttributeGetType($bg->handle()));

        $bgRgba = $ffi->new('double[4]');
        $ffi->uiAttributeColor(
            $bg->handle(),
            \FFI::addr($bgRgba[0]),
            \FFI::addr($bgRgba[1]),
            \FFI::addr($bgRgba[2]),
            \FFI::addr($bgRgba[3]),
        );
        $this->assertEqualsWithDelta(0.9, $bgRgba[0], 1e-9);
        $this->assertEqualsWithDelta(0.7, $bgRgba[1], 1e-9);
        $this->assertEqualsWithDelta(0.5, $bgRgba[2], 1e-9);
        $this->assertEqualsWithDelta(0.25, $bgRgba[3], 1e-9);

        // Float-channel signatures remain supported for backwards compatibility.
        $fgFloats = Attribute::color(0.1, 0.2, 0.3, 0.4);
        $bgFloats = Attribute::background(0.5, 0.6, 0.7, 0.8);
        $this->assertSame(AttributeType::Color->value, $ffi->uiAttributeGetType($fgFloats->handle()));
        $this->assertSame(AttributeType::Background->value, $ffi->uiAttributeGetType($bgFloats->handle()));
    }

    // ========================================================================
    // VALIDATION & SAFETY REGRESSION TESTS
    // ========================================================================

    /** @return list<array{string}> */
    public static function invalidUtf8Strings(): array
    {
        return [["Arial\0Bold"], ["\xFF"], ["\xF0\x9F"]];
    }

    /** @return list<array{float}> */
    public static function invalidPositiveSizes(): array
    {
        return [[0.0], [-12.0], [\NAN], [\INF], [-\INF]];
    }

    #[DataProvider('invalidUtf8Strings')]
    public function testFontDescriptorAndAttributeFamilyRejectInvalidUtf8AndNul(string $bad): void
    {
        try {
            new FontDescriptor($bad);
            $this->fail('Expected InvalidArgumentException from FontDescriptor::__construct()');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        $font = new FontDescriptor('Helvetica');
        try {
            $font->setFamily($bad);
            $this->fail('Expected InvalidArgumentException from FontDescriptor::setFamily()');
        } catch (\InvalidArgumentException) {
            $this->assertSame('Helvetica', $font->family());
        }

        $this->expectException(\InvalidArgumentException::class);
        Attribute::family($bad);
    }

    #[DataProvider('invalidPositiveSizes')]
    public function testFontDescriptorAndAttributeSizeRejectNonPositiveOrNonFinite(float $bad): void
    {
        try {
            new FontDescriptor('Arial', $bad);
            $this->fail('Expected InvalidArgumentException from FontDescriptor::__construct()');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        $font = new FontDescriptor('Arial', 14.0);
        try {
            $font->setSize($bad);
            $this->fail('Expected InvalidArgumentException from FontDescriptor::setSize()');
        } catch (\InvalidArgumentException) {
            $this->assertSame(14.0, $font->size());
        }

        $this->expectException(\InvalidArgumentException::class);
        Attribute::size($bad);
    }

    /** @return list<array{int, TextWeight}> */
    public static function intermediateWeights(): array
    {
        return [
            [450,  TextWeight::Normal],
            [460,  TextWeight::Medium],
            [250,  TextWeight::UltraLight],
            [550,  TextWeight::Medium],
            [325,  TextWeight::Light],
            [330,  TextWeight::Book],
            [40,   TextWeight::Minimum],
            [1200, TextWeight::Maximum],
        ];
    }

    #[DataProvider('intermediateWeights')]
    public function testFontDescriptorFromCDataSnapsIntermediateWeightsToNearestEnum(int $rawWeight, TextWeight $expected): void
    {
        $source = new FontDescriptor('Helvetica', 13.0);
        $raw = $source->toCData();
        // @phpstan-ignore property.notFound
        $raw->Weight = $rawWeight;

        $loaded = FontDescriptor::fromCData($raw);

        $this->assertSame('Helvetica', $loaded->family());
        $this->assertSame(13.0, $loaded->size());
        $this->assertSame($expected, $loaded->weight());
    }

    public function testTextLayoutRejectsNonFiniteWidthAndAllowsNegativeOrZero(): void
    {
        $str = new AttributedString('Hello World');

        foreach ([\NAN, \INF, -\INF] as $badWidth) {
            try {
                new TextLayout($str, null, $badWidth);
                $this->fail('Expected InvalidArgumentException from TextLayout::__construct()');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        // Negative width is valid in libui (infinite wrap width).
        $layout = new TextLayout($str, null, -1.0);
        $this->assertSame(-1.0, $layout->width());
        $this->assertGreaterThan(0.0, $layout->extents()[0]);

        foreach ([\NAN, \INF, -\INF] as $badWidth) {
            try {
                $layout->setWidth($badWidth);
                $this->fail('Expected InvalidArgumentException from TextLayout::setWidth()');
            } catch (\InvalidArgumentException) {
                $this->assertSame(-1.0, $layout->width());
            }
        }

        $layout->setWidth(0.0);
        $this->assertSame(0.0, $layout->width());
        $layout->free();
    }

    public function testTextLayoutRejectsFreedStringAndFreedLayoutOperations(): void
    {
        $freedString = new AttributedString('gone');
        $freedString->free();

        try {
            new TextLayout($freedString);
            $this->fail('Expected LogicException constructing TextLayout from freed AttributedString');
        } catch (\LogicException) {
            $this->addToAssertionCount(1);
        }

        $layout = new TextLayout(new AttributedString('live'));
        $layout->free();

        foreach ([
            $layout->handle(...),
            static fn () => $layout->setWidth(100.0),
            static fn () => $layout->setFont(new FontDescriptor()),
            static fn () => $layout->setAlign(DrawTextAlign::Center),
            $layout->extents(...),
            $layout->height(...),
        ] as $call) {
            try {
                $call();
                $this->fail('Expected LogicException on freed TextLayout');
            } catch (\LogicException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testAttributedStringAppendEmptyLeavesAttributeUntransferredAndRejectsReversedRange(): void
    {
        $str = new AttributedString('Hello');
        $attr = Attribute::weight(TextWeight::Bold);

        // Appending an empty string must leave the attribute live (not transferred).
        $str->append('', $attr);
        $this->assertSame('Hello', $str->text());
        $this->assertFalse(\FFI::isNull($attr->handle()));

        // Reversed range ($start > $end) must throw without transferring the attribute.
        try {
            $str->setAttribute($attr, 4, 1);
            $this->fail('Expected InvalidArgumentException for reversed attribute range');
        } catch (\InvalidArgumentException) {
            $this->assertFalse(\FFI::isNull($attr->handle()));
        }

        // The untransferred attribute can still be applied to a valid non-empty range.
        $str->setAttribute($attr, 0, 5);
        $this->expectException(\LogicException::class);
        $attr->handle();
    }
}
