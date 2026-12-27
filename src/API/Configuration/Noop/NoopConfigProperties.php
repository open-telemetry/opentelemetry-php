<?php

declare(strict_types=1);

namespace OpenTelemetry\API\Configuration\Noop;

use OpenTelemetry\API\Configuration\ConfigProperties;

/**
 * @experimental
 */
class NoopConfigProperties implements ConfigProperties
{
    #[\Override]
    public function get(string $id): mixed
    {
        return null;
    }

    #[\Override]
    public function has(string $name): bool
    {
        return false;
    }

    #[\Override]
    public function getPropertyKeys(): array
    {
        return [];
    }

    #[\Override]
    public function getString(string $name): ?string
    {
        return null;
    }

    #[\Override]
    public function getBool(string $name): ?bool
    {
        return null;
    }

    #[\Override]
    public function getInt(string $name): ?int
    {
        return null;
    }

    #[\Override]
    public function getFloat(string $name): ?float
    {
        return null;
    }

    #[\Override]
    public function getStringList(string $name): ?array
    {
        return null;
    }

    #[\Override]
    public function getBoolList(string $name): ?array
    {
        return null;
    }

    #[\Override]
    public function getIntList(string $name): ?array
    {
        return null;
    }

    #[\Override]
    public function getFloatList(string $name): ?array
    {
        return null;
    }

    #[\Override]
    public function getMapping(string $name): ?ConfigProperties
    {
        return null;
    }

    #[\Override]
    public function getMappingList(string $name): ?array
    {
        return null;
    }
}
