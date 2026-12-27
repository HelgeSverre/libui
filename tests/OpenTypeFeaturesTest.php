<?php

declare(strict_types=1);

namespace Libui\Tests;

use Libui\Generated\Enum\AttributeType;
use Libui\Text\Attribute;
use Libui\Text\OpenTypeFeatures;

final class OpenTypeFeaturesTest extends LibuiTestCase
{
    public function testConstructsWithNonNullHandle(): void
    {
        $features = new OpenTypeFeatures();
        $this->assertFalse(\FFI::isNull($features->handle()));
    }

    public function testAddReturnsSameInstance(): void
    {
        $features = new OpenTypeFeatures();
        $this->assertSame($features, $features->add('liga', 1));
    }

    public function testGetRoundTripsAddedFeature(): void
    {
        $features = new OpenTypeFeatures();
        $features->add('liga', 1);

        $this->assertSame(1, $features->get('liga'));
    }

    public function testGetReturnsNullForMissingFeature(): void
    {
        $features = new OpenTypeFeatures();
        $features->add('liga', 1);

        $this->assertNull($features->get('zzzz'));
    }

    public function testAddRejectsShortTag(): void
    {
        $features = new OpenTypeFeatures();
        $this->expectException(\InvalidArgumentException::class);
        $features->add('lig', 1);
    }

    public function testFeaturesAttributeConstructs(): void
    {
        $features = new OpenTypeFeatures();
        $features->add('liga', 1);

        $attribute = new Attribute(AttributeType::Features, 0, 4, $features);

        $this->assertInstanceOf(Attribute::class, $attribute);
        $this->assertFalse(\FFI::isNull($attribute->handle()));
    }

    public function testFeaturesAttributeRejectsNonFeaturesParam(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Attribute(AttributeType::Features, 0, 4, 'not-features');
    }

    public function testRemoveDeletesAddedFeatureAndReturnsSelf(): void
    {
        $features = new OpenTypeFeatures();
        $features->add('liga', 1)->add('smcp', 1)->add('zero', 1);

        $this->assertSame(1, $features->get('liga'));
        // Remove non-final sorted entry
        $this->assertSame($features, $features->remove('liga'));
        $this->assertNull($features->get('liga'));
        $this->assertSame(1, $features->get('smcp'));
        $this->assertSame(1, $features->get('zero'));

        // Remove final sorted entry
        $this->assertSame($features, $features->remove('zero'));
        $this->assertNull($features->get('zero'));
        $this->assertSame(1, $features->get('smcp'));

        // Removing a missing tag is a safe no-op
        $this->assertSame($features, $features->remove('xxxx'));
        $this->assertSame(1, $features->get('smcp'));
    }

    public function testRemoveHandlesNumericTagsWithoutKeyCoercion(): void
    {
        $features = new OpenTypeFeatures();
        $features->add('0001', 2)->add('1234', 3);

        $features->remove('0001');

        $this->assertNull($features->get('0001'));
        $this->assertSame(3, $features->get('1234'));

        $features->remove('1234');
        $this->assertNull($features->get('1234'));
    }

    public function testRemoveRejectsInvalidTagLength(): void
    {
        $features = new OpenTypeFeatures();

        $this->expectException(\InvalidArgumentException::class);
        $features->remove('lig');
    }

    public function testRemoveRejectsFreedFeatures(): void
    {
        $features = new OpenTypeFeatures();
        $features->free();

        $this->expectException(\LogicException::class);
        $features->remove('liga');
    }

    public function testAttributeFeaturesFactoryConstructsValidAttribute(): void
    {
        $features = new OpenTypeFeatures();
        $features->add('smcp', 1);

        $attribute = Attribute::features($features);

        $this->assertFalse(\FFI::isNull($attribute->handle()));
        $this->assertSame(AttributeType::Features->value, \Libui\Ffi::get()->uiAttributeGetType($attribute->handle()));
    }
}
