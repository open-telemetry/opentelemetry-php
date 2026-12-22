<?php

declare(strict_types=1);

namespace OpenTelemetry\SDK\Common\Configuration\Parser;

use InvalidArgumentException;

class MapParser
{
    private const VARIABLE_SEPARATOR = ',';
    private const KEY_VALUE_SEPARATOR = '=';

    public static function parse($value): array
    {
        if (is_array($value)) {
            return $value;
        }
        $result = [];
        foreach (self::pairs($value === null ? null : (string) $value) as $key => $value) {
            $result[$key] = $value;
        }

        return $result;
    }

    /**
     * Like {@see parse()}, but percent-decodes each key and value. `+` stays a plus, as in RFC 3986 rather
     * than form encoding. Pairs are decoded in order, so of keys that decode alike the last one wins.
     * Values are strings, so scalars in an array are cast.
     *
     * Error messages name the key but not the value, which may be a secret.
     *
     * @throws InvalidArgumentException when a pair is malformed, a value isn't a scalar, a `%` doesn't
     *     start an encoded byte, a key or value doesn't decode to UTF-8, or a key decodes to blank
     * @return array<array-key, string>
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/resource/sdk.md#specifying-resource-information-via-an-environment-variable
     */
    public static function parsePercentEncoded(mixed $value): array
    {
        $result = [];
        $pairs = is_array($value) ? $value : self::pairs($value === null ? null : (string) $value);
        foreach ($pairs as $key => $value) {
            $name = self::printable((string) $key);
            $decodedKey = trim(self::decode((string) $key, sprintf('Key "%s"', $name)));
            if ($decodedKey === '') {
                throw new InvalidArgumentException(sprintf('Key "%s" decodes to an empty key', $name));
            }
            $result[$decodedKey] = self::decode(self::stringValue($value, $name), sprintf('The value of "%s"', $name));
        }

        return $result;
    }

    /**
     * Percent-decodes the values of a parsed map as W3C Baggage does, for lists in that format such as OTLP
     * headers. Keys are tokens, which may contain a `%`, so they are left alone. A `%` that doesn't start an
     * encoded byte is kept, and bytes that aren't UTF-8 become U+FFFD.
     *
     * @throws InvalidArgumentException when a value isn't a scalar
     * @return array<array-key, string>
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/protocol/exporter.md#specifying-headers-via-environment-variables
     * @see https://www.w3.org/TR/baggage/#value
     */
    public static function decodeValues(array $map): array
    {
        $substitute = mb_substitute_character();
        mb_substitute_character(0xFFFD);

        try {
            $result = [];
            foreach ($map as $key => $value) {
                $result[$key] = mb_scrub(rawurldecode(self::stringValue($value, self::printable((string) $key))), 'UTF-8');
            }

            return $result;
        } finally {
            mb_substitute_character($substitute);
        }
    }

    private static function stringValue(mixed $value, string $name): string
    {
        if (!is_scalar($value)) {
            throw new InvalidArgumentException(sprintf('The value of "%s" is not a string', $name));
        }

        return (string) $value;
    }

    /**
     * Escapes what could break a log line: control characters, and any bytes that aren't UTF-8.
     */
    private static function printable(string $key): string
    {
        return addcslashes($key, mb_check_encoding($key, 'UTF-8') ? "\0..\37\177" : "\0..\37\177..\377");
    }

    /**
     * Keys may repeat, as they do in the list.
     *
     * @return iterable<string, string>
     */
    private static function pairs(?string $value): iterable
    {
        if ($value === null || trim($value) === '') {
            return;
        }

        foreach (explode(self::VARIABLE_SEPARATOR, $value) as $pair) {
            if (trim($pair) === '') {
                continue;
            }
            self::validateKeyValuePair($pair);

            /** @psalm-suppress PossiblyUndefinedArrayOffset */
            [$key, $value] = explode(self::KEY_VALUE_SEPARATOR, $pair, 2);

            yield trim($key) => trim($value);
        }
    }

    private static function decode(string $encoded, string $subject): string
    {
        if (preg_match('/%(?![0-9A-Fa-f]{2})/', $encoded)) {
            throw new InvalidArgumentException(sprintf('%s has a "%%" that is not followed by two hex digits', $subject));
        }
        $decoded = rawurldecode($encoded);
        if (!mb_check_encoding($decoded, 'UTF-8')) {
            throw new InvalidArgumentException(sprintf('%s does not decode to UTF-8', $subject));
        }

        return $decoded;
    }

    private static function validateKeyValuePair(string $pair)
    {
        if (!str_contains($pair, self::KEY_VALUE_SEPARATOR)) {
            throw new InvalidArgumentException(sprintf(
                'Key-Value pair "%s" does not contain separator "%s"',
                $pair,
                self::KEY_VALUE_SEPARATOR
            ));
        }
        if (trim(explode(self::KEY_VALUE_SEPARATOR, $pair, 2)[0]) === '') {
            throw new InvalidArgumentException(sprintf(
                'Key-Value pair "%s" has an empty key',
                $pair,
            ));
        }
    }
}
