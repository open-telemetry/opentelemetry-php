<?php

declare(strict_types=1);

namespace OpenTelemetry\Tests\Unit\Config\SDK\Parser;

use InvalidArgumentException;
use OpenTelemetry\Config\SDK\Parser\AttributesParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(AttributesParser::class)]
class AttributesParserTest extends TestCase
{
    public function test_parse_attributes_list(): void
    {
        $string = 'key1=value1,key2=value2';
        $expected = [
            'key1' => 'value1',
            'key2' => 'value2',
        ];

        $this->assertEquals($expected, AttributesParser::parseAttributesList($string));
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/resource/sdk.md#specifying-resource-information-via-an-environment-variable
     */
    public function test_parse_attributes_list_decodes_keys_and_values(): void
    {
        $string = 'my%3Dkey=a+b,key2=%2C%3D';
        $expected = [
            'my=key' => 'a+b',
            'key2' => ',=',
        ];

        $this->assertSame($expected, AttributesParser::parseAttributesList($string));
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/resource/sdk.md#specifying-resource-information-via-an-environment-variable
     */
    public function test_parse_attributes_list_rejects_bad_encoding(): void
    {
        $this->expectException(InvalidArgumentException::class);

        AttributesParser::parseAttributesList('%FF=x');
    }

    public function test_apply_include_exclude(): void
    {
        $attributes = [
            'foo.key1' => 'value1',
            'foo.key2' => 'value2',
            'foo.key3' => 'value3',
            'bar.key1' => 'value4',
            'baz.key1' => 'value5',
            'baz.key2' => 'value6',
        ];
        $included = ['foo.*', 'ba?.*'];
        $excluded = ['*.key2'];

        $expected = [
            'foo.key1' => 'value1',
            'foo.key3' => 'value3',
            'bar.key1' => 'value4',
            'baz.key1' => 'value5',
        ];

        $this->assertEquals($expected, AttributesParser::applyIncludeExclude($attributes, $included, $excluded));
    }

    public function test_parse_attributes(): void
    {
        $input = [
            ['name' => 'service.name', 'value' => 'unknown_service'],
            ['name' => 'string_key', 'value' => 'value', 'type' => 'string'],
            ['name' => 'bool_key', 'value' => true, 'type' => 'bool'],
            ['name' => 'int_key', 'value' => 1, 'type' => 'int'],
            ['name' => 'double_key', 'value' => 1.1, 'type' => 'double'],
            ['name' => 'string_array_key', 'value' => ['value1', 'value2'], 'type' => 'string_array'],
            ['name' => 'bool_array_key', 'value' => [true, false], 'type' => 'bool_array'],
            ['name' => 'int_array_key', 'value' => [1, 2], 'type' => 'int_array'],
            ['name' => 'double_array_key', 'value' => [1.1, 2.2], 'type' => 'double_array'],
            ['name' => 'array_with_nulls', 'value' => [1, null, 2], 'type' => 'int_array'],
            ['name' => 'null', 'value' => null],
        ];
        $expected = [
            'service.name' => 'unknown_service',
            'string_key' => 'value',
            'bool_key' => true,
            'int_key' => 1,
            'double_key' => 1.1,
            'string_array_key' => ['value1', 'value2'],
            'bool_array_key' => [true, false],
            'int_array_key' => [1, 2],
            'double_array_key' => [1.1, 2.2],
            'array_with_nulls' => [1,2],
        ];

        /**
         * @psalm-suppress InvalidArgument
         * @phpstan-ignore-next-line
         */
        $this->assertEquals($expected, AttributesParser::parseAttributes($input));
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/configuration/data-model.md#yaml-file-format
     */
    #[TestWith(['True', true])]
    #[TestWith(['FALSE', false])]
    #[TestWith(['on', null])]
    #[TestWith(['yes', null])]
    #[TestWith(['1', null])]
    public function test_apply_bool_type_reads_core_schema_strings(string $value, ?bool $expected): void
    {
        if ($expected === null) {
            $this->expectException(InvalidArgumentException::class);
        }

        $this->assertSame($expected, AttributesParser::applyType($value, 'bool'));
        $this->assertSame([$expected], AttributesParser::applyType([$value], 'bool_array'));
    }

    public function test_empty_included(): void
    {
        $attributes = [
            'foo.key1' => 'value1',
        ];
        $included = [];
        $excluded = [];
        $expected = [];

        $this->assertEquals($expected, AttributesParser::applyIncludeExclude($attributes, $included, $excluded));
    }

    /**
     * "If omitted, all attributes are included"
     */
    public function test_null_included(): void
    {
        $attributes = [
            'foo.key1' => 'value1',
        ];
        $included = null;
        $excluded = [];
        $expected = [
            'foo.key1' => 'value1',
        ];

        $this->assertEquals($expected, AttributesParser::applyIncludeExclude($attributes, $included, $excluded));
    }
}
