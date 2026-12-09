<?php

declare(strict_types=1);

namespace OpenTelemetry\SDK\Common\Configuration;

use function in_array;

/**
 * @internal
 */
final class EnvResolver implements \OpenTelemetry\API\Configuration\ConfigEnv\EnvResolver
{
    #[\Override]
    public function string(string $name): ?string
    {
        if (!Configuration::has($name)) {
            return null;
        }

        return Configuration::getString($name);
    }

    #[\Override]
    public function enum(string $name, array $values): ?string
    {
        if (!Configuration::has($name)) {
            return null;
        }

        $value = Configuration::getEnum($name);
        if (!in_array($value, $values, true)) {
            return null;
        }

        return $value;
    }

    #[\Override]
    public function bool(string $name): ?bool
    {
        if (!Configuration::has($name)) {
            return null;
        }

        return Configuration::getBoolean($name);
    }

    #[\Override]
    public function int(string $name, ?int $min = 0, ?int $max = Configuration::MAXIMUM_INTEGER): int|null
    {
        $value = Configuration::resolveNumeric($name, VariableTypes::INTEGER, $min, $max);

        return $value === null ? null : (int) $value;
    }

    #[\Override]
    public function numeric(string $name, float|int|null $min = 0, float|int|null $max = Configuration::MAXIMUM_INTEGER): float|int|null
    {
        return Configuration::getType($name) === VariableTypes::INTEGER
            ? Configuration::resolveNumeric($name, VariableTypes::INTEGER, $min, $max)
            : Configuration::resolveNumeric($name, VariableTypes::FLOAT, $min, $max);
    }

    #[\Override]
    public function list(string $name): ?array
    {
        if (!Configuration::has($name)) {
            return null;
        }

        /** @var list<string> $value */
        $value = Configuration::getList($name);

        return $value;
    }

    #[\Override]
    public function map(string $name): ?array
    {
        if (!Configuration::has($name)) {
            return null;
        }

        return Configuration::getMap($name);
    }
}
