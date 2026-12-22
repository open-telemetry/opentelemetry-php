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

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/resource/sdk.md#specifying-resource-information-via-an-environment-variable
     */
    public function test_parse_percent_encoded_decodes_an_array_in_order_as_strings(): void
    {
        $this->assertSame(
            ['a=b' => 'c+d', 'n' => '1', 'f' => '1.5', 'b' => '1', 'x' => '2'],
            MapParser::parsePercentEncoded(['a%3Db' => 'c+d', 'n' => 1, 'f' => 1.5, 'b' => true, 'x' => '1', '%78' => '2']),
        );
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/resource/sdk.md#specifying-resource-information-via-an-environment-variable
     */
    public function test_parse_percent_encoded_trims_decoded_keys(): void
    {
        $this->assertSame(['service.name' => ' x'], MapParser::parsePercentEncoded('%20service.name%09=%20x'));
    }

    #[TestWith(["k\xFF=x", 'Key "k\377" does not decode to UTF-8'])]
    #[TestWith(["k\n%=x", 'Key "k\n%" has a "%" that is not followed by two hex digits'])]
    #[TestWith(['zażółć=50%', 'The value of "zażółć" has a "%" that is not followed by two hex digits'])]
    #[TestWith(['k=secret%', 'The value of "k" has a "%" that is not followed by two hex digits'])]
    #[TestWith(['k=secret%FF', 'The value of "k" does not decode to UTF-8'])]
    public function test_parse_percent_encoded_error_names_the_key_but_not_the_value(string $value, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        MapParser::parsePercentEncoded($value);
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
    #[TestWith([['k' => ['x']]])]
    #[TestWith([['k' => null]])]
    public function test_parse_percent_encoded_rejects_bad_encoding(string|array $value): void
    {
        $this->expectException(InvalidArgumentException::class);

        MapParser::parsePercentEncoded($value);
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/protocol/exporter.md#specifying-headers-via-environment-variables
     * @see https://www.w3.org/TR/baggage/#value
     */
    public function test_decode_values_follows_baggage(): void
    {
        $this->assertSame(
            ['x%41' => 'b c', 'k' => '50%', 'u' => "a\u{FFFD}b", 'e' => 'é', 'n' => '1', 'p' => 'a+b'],
            MapParser::decodeValues(['x%41' => 'b%20c', 'k' => '50%', 'u' => 'a%FFb', 'e' => '%C3%A9', 'n' => 1, 'p' => 'a+b']),
        );
    }

    public function test_decode_values_rejects_a_non_scalar_value(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The value of "k" is not a string');

        MapParser::decodeValues(['k' => ['x']]);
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
