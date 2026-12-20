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

        if (null === $value || trim((string) $value) === '') {
            return $result;
        }

        foreach (explode(self::VARIABLE_SEPARATOR, (string) $value) as $pair) {
            if (trim($pair) === '') {
                continue;
            }
            self::validateKeyValuePair($pair);

            /** @psalm-suppress PossiblyUndefinedArrayOffset */
            [$key, $value] = explode(self::KEY_VALUE_SEPARATOR, $pair, 2);
            $result[trim($key)] = trim($value);
        }

        return $result;
    }

    /**
     * Percent-decodes keys and string values. `+` stays a plus, as in RFC 3986 rather than form encoding.
     * Keys that decode alike collide, and the last one wins, as for keys written the same.
     *
     * @throws InvalidArgumentException when a `%` doesn't start an encoded byte, a key or value doesn't
     *     decode to UTF-8, or a key decodes to blank
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/resource/sdk.md#specifying-resource-information-via-an-environment-variable
     */
    public static function decode(array $map): array
    {
        $result = [];
        foreach ($map as $key => $value) {
            $decodedKey = self::decodeString((string) $key);
            if (trim($decodedKey) === '') {
                throw new InvalidArgumentException(sprintf('Key "%s" decodes to an empty key', $key));
            }
            $result[$decodedKey] = is_string($value) ? self::decodeString($value) : $value;
        }

        return $result;
    }

    private static function decodeString(string $encoded): string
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
