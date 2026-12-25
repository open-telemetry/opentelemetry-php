<?php

declare(strict_types=1);

namespace OpenTelemetry\Tests\Unit\API\Configuration\Noop;

use OpenTelemetry\API\Configuration\Noop\NoopConfigProperties;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(NoopConfigProperties::class)]
class NoopConfigPropertiesTest extends TestCase
{
    public function test_get(): void
    {
        $properties = new NoopConfigProperties();
        $this->assertNull($properties->get('foo'));
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/configuration/api.md#get-instrumentation-config
     */
    public function test_behaves_as_an_empty_node(): void
    {
        $properties = new NoopConfigProperties();

        $this->assertFalse($properties->has('foo'));
        $this->assertSame([], $properties->getPropertyKeys());
        $this->assertNull($properties->getString('foo'));
        $this->assertNull($properties->getBool('foo'));
        $this->assertNull($properties->getInt('foo'));
        $this->assertNull($properties->getFloat('foo'));
        $this->assertNull($properties->getStringList('foo'));
        $this->assertNull($properties->getBoolList('foo'));
        $this->assertNull($properties->getIntList('foo'));
        $this->assertNull($properties->getFloatList('foo'));
        $this->assertNull($properties->getMapping('foo'));
        $this->assertNull($properties->getMappingList('foo'));
    }
}
