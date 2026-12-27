<?php

declare(strict_types=1);

namespace OpenTelemetry\API\Instrumentation\AutoInstrumentation;

use OpenTelemetry\API\Configuration\ConfigProperties;
use OpenTelemetry\API\Configuration\Noop\NoopConfigProperties;

/**
 * @experimental
 */
final class ConfigurationRegistry implements ConfigProperties
{
    private array $configurations = [];

    /**
     * @param ConfigProperties $node node the accessors read, which {@see add()} does not change
     */
    public function __construct(
        private readonly ConfigProperties $node = new NoopConfigProperties(),
    ) {
    }

    public function add(InstrumentationConfiguration $configuration): self
    {
        $this->configurations[$configuration::class] = $configuration;

        return $this;
    }

    /**
     * @template C of InstrumentationConfiguration
     * @psalm-suppress MoreSpecificImplementedParamType
     * @param class-string<C> $id
     * @return C|null
     */
    #[\Override]
    public function get(string $id): ?InstrumentationConfiguration
    {
        return $this->configurations[$id] ?? null;
    }

    #[\Override]
    public function has(string $name): bool
    {
        return $this->node->has($name);
    }

    #[\Override]
    public function getPropertyKeys(): array
    {
        return $this->node->getPropertyKeys();
    }

    #[\Override]
    public function getString(string $name): ?string
    {
        return $this->node->getString($name);
    }

    #[\Override]
    public function getBool(string $name): ?bool
    {
        return $this->node->getBool($name);
    }

    #[\Override]
    public function getInt(string $name): ?int
    {
        return $this->node->getInt($name);
    }

    #[\Override]
    public function getFloat(string $name): ?float
    {
        return $this->node->getFloat($name);
    }

    #[\Override]
    public function getStringList(string $name): ?array
    {
        return $this->node->getStringList($name);
    }

    #[\Override]
    public function getBoolList(string $name): ?array
    {
        return $this->node->getBoolList($name);
    }

    #[\Override]
    public function getIntList(string $name): ?array
    {
        return $this->node->getIntList($name);
    }

    #[\Override]
    public function getFloatList(string $name): ?array
    {
        return $this->node->getFloatList($name);
    }

    #[\Override]
    public function getMapping(string $name): ?ConfigProperties
    {
        return $this->node->getMapping($name);
    }

    #[\Override]
    public function getMappingList(string $name): ?array
    {
        return $this->node->getMappingList($name);
    }
}
