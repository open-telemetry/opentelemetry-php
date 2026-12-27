<?php

declare(strict_types=1);

namespace OpenTelemetry\Tests\Unit\API\Instrumentation\AutoInstrumentation;

use OpenTelemetry\API\Configuration\ArrayConfigProperties;
use OpenTelemetry\API\Instrumentation\AutoInstrumentation\ConfigurationRegistry;
use OpenTelemetry\API\Instrumentation\AutoInstrumentation\InstrumentationConfiguration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConfigurationRegistry::class)]
class ConfigurationRegistryTest extends TestCase
{
    public function test_registry(): void
    {
        $registry = new ConfigurationRegistry();
        $config = new class() implements InstrumentationConfiguration {};
        $registry->add($config);

        $this->assertSame($config, $registry->get($config::class));
    }

    public function test_accessors_read_the_node(): void
    {
        $registry = new ConfigurationRegistry(new ArrayConfigProperties([
            'string' => 'a',
            'bool' => true,
            'int' => 1,
            'float' => 1.5,
            'strings' => ['a'],
            'bools' => [true],
            'ints' => [1],
            'floats' => [1.5],
            'mapping' => ['x' => 'y'],
            'mappings' => [['x' => 'z']],
        ]));

        $this->assertTrue($registry->has('string'));
        $this->assertFalse($registry->has('missing'));
        $this->assertSame(['string', 'bool', 'int', 'float', 'strings', 'bools', 'ints', 'floats', 'mapping', 'mappings'], $registry->getPropertyKeys());
        $this->assertSame('a', $registry->getString('string'));
        $this->assertTrue($registry->getBool('bool'));
        $this->assertSame(1, $registry->getInt('int'));
        $this->assertSame(1.5, $registry->getFloat('float'));
        $this->assertSame(['a'], $registry->getStringList('strings'));
        $this->assertSame([true], $registry->getBoolList('bools'));
        $this->assertSame([1], $registry->getIntList('ints'));
        $this->assertSame([1.5], $registry->getFloatList('floats'));
        $this->assertSame('y', $registry->getMapping('mapping')?->getString('x'));
        $this->assertSame('z', ($registry->getMappingList('mappings') ?? [])[0]->getString('x'));
    }

    public function test_added_configuration_does_not_change_the_node(): void
    {
        $registry = new ConfigurationRegistry();
        $registry->add(new class() implements InstrumentationConfiguration {});

        $this->assertSame([], $registry->getPropertyKeys());
    }
}
