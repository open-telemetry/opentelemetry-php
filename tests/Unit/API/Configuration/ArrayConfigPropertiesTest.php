<?php

declare(strict_types=1);

namespace OpenTelemetry\Tests\Unit\API\Configuration;

use OpenTelemetry\API\Configuration\ArrayConfigProperties;
use OpenTelemetry\API\Configuration\ConfigProperties;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;

#[CoversClass(ArrayConfigProperties::class)]
final class ArrayConfigPropertiesTest extends TestCase
{
    private const ACCESSORS = [
        'getString',
        'getBool',
        'getInt',
        'getFloat',
        'getStringList',
        'getBoolList',
        'getIntList',
        'getFloatList',
        'getMapping',
        'getMappingList',
    ];

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/configuration/api.md#configproperties
     */
    #[DataProvider('valueProvider')]
    public function test_accessor_returns_value_of_its_type(string $accessor, mixed $value, mixed $expected): void
    {
        $properties = new ArrayConfigProperties(['key' => $value], $this->neverLogs());

        $this->assertSame($expected, $properties->{$accessor}('key'));
    }

    public static function valueProvider(): iterable
    {
        yield 'string' => ['getString', 'a', 'a'];
        yield 'empty string' => ['getString', '', ''];
        yield 'true' => ['getBool', true, true];
        yield 'false' => ['getBool', false, false];
        yield 'int' => ['getInt', 0, 0];
        yield 'float' => ['getFloat', 1.5, 1.5];
        yield 'float from int' => ['getFloat', 1, 1.0];
        yield 'string list' => ['getStringList', ['a', 'b'], ['a', 'b']];
        yield 'bool list' => ['getBoolList', [true, false], [true, false]];
        yield 'int list' => ['getIntList', [1, 0], [1, 0]];
        yield 'float list' => ['getFloatList', [1.5, 2], [1.5, 2.0]];
        yield 'empty string list' => ['getStringList', [], []];
        yield 'empty bool list' => ['getBoolList', [], []];
        yield 'empty int list' => ['getIntList', [], []];
        yield 'empty float list' => ['getFloatList', [], []];
        yield 'empty mapping list' => ['getMappingList', [], []];
    }

    #[DataProvider('wrongTypeProvider')]
    public function test_wrong_type_is_null_and_logged(string $accessor, mixed $value, string $message): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('log')->with(LogLevel::DEBUG, $message);
        $properties = new ArrayConfigProperties(['key' => $value], $logger);

        $this->assertNull($properties->{$accessor}('key'));
    }

    public static function wrongTypeProvider(): iterable
    {
        yield 'string from float' => ['getString', 1.0, 'Ignoring configuration property "key": expected string, got float'];
        yield 'bool from string' => ['getBool', 'true', 'Ignoring configuration property "key": expected bool, got string'];
        yield 'bool from int' => ['getBool', 1, 'Ignoring configuration property "key": expected bool, got int'];
        yield 'int from string' => ['getInt', '30', 'Ignoring configuration property "key": expected int, got string'];
        yield 'int from float' => ['getInt', 1.0, 'Ignoring configuration property "key": expected int, got float'];
        yield 'float from string' => ['getFloat', '1.5', 'Ignoring configuration property "key": expected float, got string'];
        yield 'string from list' => ['getString', ['a'], 'Ignoring configuration property "key": expected string, got list'];
        yield 'string list from scalar' => ['getStringList', 'a', 'Ignoring configuration property "key": expected list of string, got string'];
        yield 'string list from mapping' => ['getStringList', ['x' => 'a'], 'Ignoring configuration property "key": expected list of string, got mapping'];
        yield 'string list with int item' => ['getStringList', ['a', 1], 'Ignoring configuration property "key[1]": expected string, got int'];
        yield 'string list with null item' => ['getStringList', [null, 'a'], 'Ignoring configuration property "key[0]": expected string, got null'];
        yield 'bool list with string item' => ['getBoolList', ['true'], 'Ignoring configuration property "key[0]": expected bool, got string'];
        yield 'int list with float item' => ['getIntList', [1.0], 'Ignoring configuration property "key[0]": expected int, got float'];
        yield 'float list with string item' => ['getFloatList', ['1'], 'Ignoring configuration property "key[0]": expected float, got string'];
        yield 'mapping from scalar' => ['getMapping', 'a', 'Ignoring configuration property "key": expected mapping, got string'];
        yield 'mapping from list' => ['getMapping', ['a', 'b'], 'Ignoring configuration property "key": expected mapping, got list'];
        yield 'mapping list from mapping' => ['getMappingList', ['x' => []], 'Ignoring configuration property "key": expected list of mapping, got mapping'];
        yield 'mapping list with scalar item' => ['getMappingList', [['x' => 1], 'a'], 'Ignoring configuration property "key[1]": expected mapping, got string'];
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/configuration/api.md#configproperties
     */
    #[DataProvider('accessorProvider')]
    public function test_null_can_be_told_from_missing(string $accessor): void
    {
        $properties = new ArrayConfigProperties(['null' => null], $this->neverLogs());

        $this->assertNull($properties->{$accessor}('null'));
        $this->assertNull($properties->{$accessor}('missing'));
        $this->assertTrue($properties->has('null'));
        $this->assertFalse($properties->has('missing'));
    }

    public static function accessorProvider(): iterable
    {
        foreach (self::ACCESSORS as $accessor) {
            yield $accessor => [$accessor];
        }
    }

    public function test_property_keys_are_strings(): void
    {
        $properties = new ArrayConfigProperties(['a' => 1, 404 => 'x', 'null' => null]);

        $this->assertSame(['a', '404', 'null'], $properties->getPropertyKeys());
        $this->assertTrue($properties->has('404'));
        $this->assertSame('x', $properties->getString('404'));
    }

    public function test_empty_node(): void
    {
        $properties = new ArrayConfigProperties();

        $this->assertSame([], $properties->getPropertyKeys());
        $this->assertFalse($properties->has('a'));
        $this->assertNull($properties->getMapping('a'));
    }

    public function test_nested_mapping(): void
    {
        $properties = new ArrayConfigProperties(['php' => ['slim' => ['enabled' => false]]]);

        $this->assertFalse($properties->getMapping('php')?->getMapping('slim')?->getBool('enabled'));
    }

    public function test_empty_mapping_is_present(): void
    {
        $mapping = (new ArrayConfigProperties(['slim' => []]))->getMapping('slim');

        $this->assertInstanceOf(ConfigProperties::class, $mapping);
        $this->assertSame([], $mapping->getPropertyKeys());
    }

    public function test_mapping_list(): void
    {
        $mappings = (new ArrayConfigProperties(['rules' => [['name' => 'a'], [], ['name' => 'b']]]))->getMappingList('rules');

        $this->assertNotNull($mappings);
        $this->assertSame(['a', null, 'b'], array_map(static fn (ConfigProperties $rule): ?string => $rule->getString('name'), $mappings));
    }

    public function test_nested_wrong_type_logs_full_path(): void
    {
        $messages = [];
        $logger = $this->createMock(LoggerInterface::class);
        $logger->method('log')->willReturnCallback(static function (mixed $level, string|\Stringable $message) use (&$messages): void {
            $messages[] = (string) $message;
        });
        $properties = new ArrayConfigProperties(['php' => ['slim' => ['enabled' => 'yes', 'rules' => [['name' => 1]]]]], $logger);
        $slim = $properties->getMapping('php')?->getMapping('slim');

        $this->assertNull($slim?->getBool('enabled'));
        $this->assertNull(($slim?->getMappingList('rules') ?? [])[0]->getString('name'));
        $this->assertSame([
            'Ignoring configuration property "php.slim.enabled": expected bool, got string',
            'Ignoring configuration property "php.slim.rules[0].name": expected string, got int',
        ], $messages);
    }

    public function test_get_is_null(): void
    {
        $properties = new ArrayConfigProperties([self::class => ['a' => 1]]);

        $this->assertNull($properties->get(self::class));
        $this->assertNull($properties->getMapping(self::class)?->get('a'));
    }

    private function neverLogs(): LoggerInterface
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('log');

        return $logger;
    }
}
