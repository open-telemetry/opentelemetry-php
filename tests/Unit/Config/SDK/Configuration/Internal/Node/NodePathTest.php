<?php

declare(strict_types=1);

namespace OpenTelemetry\Tests\Unit\Config\SDK\Configuration\Internal\Node;

use OpenTelemetry\Config\SDK\Configuration\Internal\Node\ArrayNode;
use OpenTelemetry\Config\SDK\Configuration\Internal\Node\PrototypedArrayNode;
use OpenTelemetry\Config\SDK\Configuration\Internal\NodeDefinition\ArrayNodeDefinition;
use OpenTelemetry\Config\SDK\Configuration\Internal\NodeDefinition\IntegerNodeDefinition;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Builder\NodeBuilder;
use Symfony\Component\Config\Definition\Exception\InvalidTypeException;

#[CoversClass(ArrayNode::class)]
#[CoversClass(PrototypedArrayNode::class)]
final class NodePathTest extends TestCase
{
    public function test_path_below_a_list_item_includes_its_index(): void
    {
        $root = self::builder()->arrayNode('root');
        $root->arrayPrototype()->children()->arrayNode('map')->children()->integerNode('x');
        $node = $root->getNode();

        $this->expectException(InvalidTypeException::class);
        $this->expectExceptionMessage('"root.1.map.x"');

        $node->normalize([['map' => ['x' => 1]], ['map' => ['x' => 'nope']]]);
    }

    public function test_path_below_a_nested_list_item_includes_both_indices(): void
    {
        $root = self::builder()->arrayNode('root');
        $root->arrayPrototype()->arrayPrototype()->children()->integerNode('x');
        $node = $root->getNode();

        $this->expectException(InvalidTypeException::class);
        $this->expectExceptionMessage('"root.1.0.x"');

        $node->normalize([[], [['x' => 'nope']]]);
    }

    private static function builder(): NodeBuilder
    {
        $builder = new NodeBuilder();
        $builder->setNodeClass('array', ArrayNodeDefinition::class);
        $builder->setNodeClass('integer', IntegerNodeDefinition::class);

        return $builder;
    }
}
