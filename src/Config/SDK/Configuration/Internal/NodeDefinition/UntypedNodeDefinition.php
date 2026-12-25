<?php

declare(strict_types=1);

namespace OpenTelemetry\Config\SDK\Configuration\Internal\NodeDefinition;

use OpenTelemetry\Config\SDK\Configuration\Internal\Node\UntypedNode;
use Symfony\Component\Config\Definition\Builder\NodeParentInterface;
use Symfony\Component\Config\Definition\Builder\VariableNodeDefinition;

/**
 * @internal
 * @extends VariableNodeDefinition<NodeParentInterface|null>
 */
final class UntypedNodeDefinition extends VariableNodeDefinition
{
    use NodeDefinitionTrait;

    #[\Override]
    protected function instantiateNode(): UntypedNode
    {
        return new UntypedNode($this->name, $this->parent, $this->pathSeparator);
    }
}
