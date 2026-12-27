<?php

declare(strict_types=1);

namespace OpenTelemetry\API\Configuration;

/**
 * An immutable view of one mapping node of the configuration.
 *
 * An accessor returns null when the property is missing, is null or has another type. {@see has()}
 * tells null from missing. Values are not converted, except that an int is accepted as a float, so
 * `"30"` is not an int, and an unquoted `1.0` is not a string.
 *
 * `{}` and `[]` are the same empty array in PHP, so an empty node is both a mapping and a list.
 *
 * @experimental
 *
 * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/configuration/api.md#configproperties
 */
interface ConfigProperties
{
    /**
     * Configuration object created by a component provider, keyed by its class. PHP-specific, and
     * always null on a nested mapping.
     */
    public function get(string $id): mixed;

    /**
     * Whether the property is present, even if it is null.
     */
    public function has(string $name): bool;

    /** @return list<string> */
    public function getPropertyKeys(): array;

    public function getString(string $name): ?string;

    public function getBool(string $name): ?bool;

    /**
     * An integer too large for PHP is null here. `symfony/yaml` parses it as a string, so
     * {@see getString()} returns its digits.
     */
    public function getInt(string $name): ?int;

    public function getFloat(string $name): ?float;

    /** @return list<string>|null null if any item is not a string */
    public function getStringList(string $name): ?array;

    /** @return list<bool>|null null if any item is not a bool */
    public function getBoolList(string $name): ?array;

    /** @return list<int>|null null if any item is not an int */
    public function getIntList(string $name): ?array;

    /** @return list<float>|null null if any item is not a float or an int */
    public function getFloatList(string $name): ?array;

    public function getMapping(string $name): ?ConfigProperties;

    /** @return list<ConfigProperties>|null null if any item is not a mapping */
    public function getMappingList(string $name): ?array;
}
