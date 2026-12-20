<?php

declare(strict_types=1);

namespace OpenTelemetry\Tests\Unit\SDK\Common\Configuration\Parser;

use InvalidArgumentException;
use OpenTelemetry\SDK\Common\Configuration\Parser\MapParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(MapParser::class)]
class MapParserTest extends TestCase
{
    private const MAP_VALUES = [
        'empty' => [
            '',
            [],
        ],
        'single pair' => [
            'foo=bar',
            ['foo' => 'bar'],
        ],
        'multiple pairs' => [
            'foo=bar,bar=baz,baz=foo',
            ['foo' => 'bar', 'bar' => 'baz', 'baz' => 'foo'],
        ],
        'multiple items with spaces' => [
            'foo =bar,bar= baz, baz = foo',
            ['foo' => 'bar', 'bar' => 'baz', 'baz' => 'foo'],
        ],
        'base64 encoded value is split correctly and trailing equals sign is kept in value' => [
            'Authorization=Basic 1234abc=,bar=baz',
            ['Authorization' => 'Basic 1234abc=', 'bar' => 'baz'],
        ],
        'trailing comma' => [
            'foo=bar,',
            ['foo' => 'bar'],
        ],
        'leading comma' => [
            ',foo=bar',
            ['foo' => 'bar'],
        ],
        'empty and blank entries' => [
            'foo=bar,, ,bar=baz',
            ['foo' => 'bar', 'bar' => 'baz'],
        ],
    ];

    private const INVALID_VALUES = [
        'string' => ['foobar'],
        'no equals' => ['foo=bar,barbaz'],
        'empty key' => ['foo=bar,=baz'],
        'blank key' => ['foo=bar, =baz'],
    ];

    #[DataProvider('mapValueProvider')]
    public function test_map_values_return_array(string $value, array $expected): void
    {
        $this->assertSame(
            MapParser::parse($value),
            $expected
        );
    }

    #[DataProvider('invalidValueProvider')]
    public function test_invalid_values_throw_exception(string $value): void
    {
        $this->expectException(InvalidArgumentException::class);

        MapParser::parse($value);
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/resource/sdk.md#specifying-resource-information-via-an-environment-variable
     */
    public function test_parse_percent_encoded_decodes_keys_and_values(): void
    {
        $this->assertSame(
            ['a=b' => 'c+d e', 7 => '%'],
            MapParser::parsePercentEncoded('a%3Db = c+d%20e, 7=%25'),
        );
    }

    public function test_parse_percent_encoded_decodes_an_array_in_order(): void
    {
        $this->assertSame(
            ['a=b' => 'c+d', 'n' => 1, 'x' => '2'],
            MapParser::parsePercentEncoded(['a%3Db' => 'c+d', 'n' => 1, 'x' => '1', '%78' => '2']),
        );
    }

    #[TestWith(['a.b=1,a%2Eb=2', ['a.b' => '2']])]
    #[TestWith(['a=1,%61=2,a=3', ['a' => '3']])]
    public function test_parse_percent_encoded_keeps_the_last_of_keys_that_decode_alike(string $value, array $expected): void
    {
        $this->assertSame($expected, MapParser::parsePercentEncoded($value));
    }

    #[TestWith([null])]
    #[TestWith([''])]
    #[TestWith([' , '])]
    public function test_parse_percent_encoded_empty_list(?string $value): void
    {
        $this->assertSame([], MapParser::parsePercentEncoded($value));
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/resource/sdk.md#specifying-resource-information-via-an-environment-variable
     */
    #[TestWith(['%FF=x'])]
    #[TestWith(['k=%E2%82'])]
    #[TestWith(["k=\xFF"])]
    #[TestWith(['k=50%'])]
    #[TestWith(['k=%2G'])]
    #[TestWith(['%=x'])]
    #[TestWith(['%20=x'])]
    #[TestWith(['k=50%,k=ok'])]
    #[TestWith(['k=ok,foo'])]
    #[TestWith([['k' => '50%']])]
    #[TestWith([['%20' => 'x']])]
    public function test_parse_percent_encoded_rejects_bad_encoding(string|array $value): void
    {
        $this->expectException(InvalidArgumentException::class);

        MapParser::parsePercentEncoded($value);
    }

    public static function mapValueProvider(): array
    {
        return self::MAP_VALUES;
    }

    public static function invalidValueProvider(): array
    {
        return self::INVALID_VALUES;
    }
}
