<?php

declare(strict_types=1);

namespace OpenTelemetry\Config\SDK\Configuration\Internal;

use function array_unique;
use function array_values;
use Closure;
use OpenTelemetry\Config\SDK\Configuration\Internal\Node\ArrayNode;
use Symfony\Component\Config\Definition\NodeInterface;
use Symfony\Component\Config\Definition\PrototypedArrayNode;

/**
 * Per-parse state for dropping unknown keys, shared by every node a factory compiles.
 *
 * @internal
 */
final class UnknownKeys
{
    private bool $drop = false;
    private string $prefix = '';
    /** @var list<string> */
    private array $dropped = [];

    public function attachTo(NodeInterface $node): void
    {
        if ($node instanceof ArrayNode) {
            $node->setUnknownKeys($this);
            foreach ($node->getChildren() as $child) {
                $this->attachTo($child);
            }
        }
        if ($node instanceof PrototypedArrayNode) {
            $this->attachTo($node->getPrototype());
        }
    }

    /**
     * @template R
     * @param Closure(): R $process
     * @return array{R, list<string>} the result, and the paths of the keys dropped
     */
    public function collect(bool $drop, Closure $process): array
    {
        $this->drop = $drop;

        try {
            $result = $process();

            return [$result, array_values(array_unique($this->dropped))];
        } finally {
            $this->drop = false;
            $this->dropped = [];
        }
    }

    /**
     * Processes a component provider's own tree, so that the paths it drops are recorded under
     * `$path`, the path of the node holding the component.
     *
     * @template R
     * @param Closure(): R $process
     * @return R
     */
    public function within(string $path, Closure $process): mixed
    {
        $prefix = $this->prefix;
        $this->prefix .= $path . '.';

        try {
            return $process();
        } finally {
            $this->prefix = $prefix;
        }
    }

    public function drops(): bool
    {
        return $this->drop;
    }

    public function drop(string $path): void
    {
        $this->dropped[] = $this->prefix . $path;
    }
}
