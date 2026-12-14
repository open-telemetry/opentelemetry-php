<?php

declare(strict_types=1);

namespace OpenTelemetry\Config\SDK\Configuration\Internal;

use OpenTelemetry\API\Configuration\Config\ComponentProvider;
use OpenTelemetry\API\Configuration\Context;

/**
 * @template T
 * @implements \OpenTelemetry\API\Configuration\Config\ComponentPlugin<T>
 *
 * @internal
 */
final class ComponentPlugin implements \OpenTelemetry\API\Configuration\Config\ComponentPlugin
{
    /**
     * A cache is loaded without calling the constructor, so this needs a default for a cache
     * written before it existed. A readonly property can't have one.
     *
     * @var list<string>
     */
    private array $droppedKeys = [];

    /**
     * @param array $properties resolved properties according to component provider config
     * @param ComponentProvider<T> $provider component provider used to create the component
     * @param list<string> $droppedKeys paths of the unknown keys dropped from the configuration
     */
    public function __construct(
        private readonly array $properties,
        private readonly ComponentProvider $provider,
        array $droppedKeys = [],
    ) {
        $this->droppedKeys = $droppedKeys;
    }

    #[\Override]
    public function create(Context $context): mixed
    {
        if ($this->droppedKeys !== []) {
            $context = $context->withExtension(new DroppedKeys($this->droppedKeys));
        }

        return $this->provider->createPlugin($this->properties, $context);
    }
}
