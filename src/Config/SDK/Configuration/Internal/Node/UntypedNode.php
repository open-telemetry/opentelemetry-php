<?php

declare(strict_types=1);

namespace OpenTelemetry\Config\SDK\Configuration\Internal\Node;

use OpenTelemetry\Config\SDK\Configuration\Internal\EnvSubstitutionNormalization;
use Symfony\Component\Config\Definition\VariableNode;

/**
 * A node without a schema. Unlike in {@see \OpenTelemetry\Config\SDK\Configuration\Internal\Node\VariableNode},
 * a substituted value below it gets its type from its content.
 *
 * @see EnvSubstitutionNormalization::resolveType()
 *
 * @internal
 */
final class UntypedNode extends VariableNode
{
    use NodeTrait;
}
