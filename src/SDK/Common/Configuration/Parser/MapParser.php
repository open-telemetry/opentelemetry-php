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
     * Like {@see parse()}, but percent-decodes each key and string value. `+` stays a plus, as in RFC 3986
     * rather than form encoding. Pairs are decoded in order, so of keys that decode alike the last one wins.
     *
     * @throws InvalidArgumentException when a pair is malformed, a `%` doesn't start an encoded byte, a key
     *     or value doesn't decode to UTF-8, or a key decodes to blank
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/resource/sdk.md#specifying-resource-information-via-an-environment-variable
     */
    public static function parsePercentEncoded(mixed $value): array
    {
        $result = [];
        $pairs = is_array($value) ? $value : self::pairs($value === null ? null : (string) $value);
        foreach ($pairs as $key => $value) {
            $decodedKey = self::decode((string) $key);
            if (trim($decodedKey) === '') {
                throw new InvalidArgumentException(sprintf('Key "%s" decodes to an empty key', $key));
            }
            $result[$decodedKey] = is_string($value) ? self::decode($value) : $value;
        }

        return $result;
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

    private static function decode(string $encoded): string
    {
        if (preg_match('/%(?![0-9A-Fa-f]{2})/', $encoded)) {
            throw new InvalidArgumentException(sprintf('"%s" has a "%%" that is not followed by two hex digits', $encoded));
        }
        $decoded = rawurldecode($encoded);
        if (!mb_check_encoding($decoded, 'UTF-8')) {
            throw new InvalidArgumentException(sprintf('"%s" does not decode to UTF-8', $encoded));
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
