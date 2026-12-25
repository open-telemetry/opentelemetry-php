<?php

declare(strict_types=1);

namespace OpenTelemetry\Config\SDK\Configuration\Internal;

use const FILTER_DEFAULT;
use const FILTER_FLAG_ALLOW_HEX;
use const FILTER_NULL_ON_FAILURE;
use const FILTER_VALIDATE_FLOAT;
use const FILTER_VALIDATE_INT;
use function filter_var;
use InvalidArgumentException;
use function is_array;
use function is_int;
use function is_string;
use OpenTelemetry\Config\SDK\Configuration\Environment\EnvReader;
use OpenTelemetry\Config\SDK\Configuration\Internal\Node\FloatNode;
use OpenTelemetry\Config\SDK\Configuration\Internal\Node\IntegerNode;
use OpenTelemetry\Config\SDK\Configuration\Internal\Node\UntypedNode;
use OpenTelemetry\Config\SDK\Configuration\Internal\Node\VariableNode;
use function preg_match;
use function sprintf;
use function stripos;
use Symfony\Component\Config\Definition\ArrayNode;
use Symfony\Component\Config\Definition\NodeInterface;
use Symfony\Component\Config\Definition\PrototypedArrayNode;
use Symfony\Component\Config\Definition\ScalarNode;
use function trim;

/**
 * @internal
 */
final class EnvSubstitutionNormalization implements Normalization
{
    public function __construct(
        private readonly EnvReader $envReader,
    ) {
    }

    #[\Override]
    public function applyToNode(NodeInterface $node, mixed $value): mixed
    {
        if ($node instanceof PrototypedArrayNode && is_array($value)) {
            foreach ($value as $k => $v) {
                if (($r = $this->applyToNode($node->getPrototype(), $v)) !== $v) {
                    $value[$k] = $r;
                }
            }

            return $value;
        }
        if ($node instanceof ArrayNode && is_array($value)) {
            foreach ($value as $k => $v) {
                // Keys with no declared child are left alone: either they are unknown and about to
                // be rejected, or a `beforeNormalization()` closure is going to fold them away.
                if (!$child = $node->getChildren()[$k] ?? null) {
                    continue;
                }
                if (($r = $this->applyToNode($child, $v)) !== $v) {
                    $value[$k] = $r;
                }
            }

            return $value;
        }
        if ($node instanceof ScalarNode && is_string($value)) {
            [$filter, $flags] = match (true) {
                $node instanceof IntegerNode => [FILTER_VALIDATE_INT, FILTER_FLAG_ALLOW_HEX],
                $node instanceof FloatNode => [FILTER_VALIDATE_FLOAT, 0],
                default => [FILTER_DEFAULT, 0],
            };

            return $this->replaceEnvVariables($value, $filter, $flags);
        }
        if ($node instanceof VariableNode) {
            return $this->replaceEnvVariablesRecursive($value);
        }
        if ($node instanceof UntypedNode) {
            return $this->replaceUntyped($value, $node->getPath());
        }

        return $value;
    }

    private function replaceEnvVariables(string $value, int $filter = FILTER_DEFAULT, int $flags = 0): mixed
    {
        $replaced = Substitution::process($value, $this->envReader);

        if ($value === $replaced) {
            return $value;
        }
        if (trim($replaced, " \t\r\n") === '') {
            return null;
        }

        return filter_var($replaced, $filter, $flags | FILTER_NULL_ON_FAILURE) ?? $replaced;
    }

    private function replaceUntyped(mixed $value, string $path): mixed
    {
        if (is_array($value)) {
            foreach ($value as $k => $v) {
                if (($r = $this->replaceUntyped($v, $path . '.' . $k)) !== $v) {
                    $value[$k] = $r;
                }
            }
        }
        if (!is_string($value)) {
            return $value;
        }

        try {
            $replaced = $this->replaceEnvVariables($value);
        } catch (InvalidArgumentException) {
            // The caught message quotes the value, which may hold a secret.
            throw new InvalidArgumentException(sprintf('Invalid environment variable substitution at path "%s"', $path));
        }

        return $replaced === $value || !is_string($replaced) ? $replaced : self::resolveType($replaced);
    }

    /**
     * Resolves a substituted scalar by a subset of the YAML 1.2 core schema: booleans, integers,
     * hexadecimal integers and floats. Everything else stays a string, including `null`, `~`,
     * `0o17`, `.inf` and `.nan`.
     *
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/configuration/data-model.md#environment-variable-substitution
     */
    private static function resolveType(string $value): string|bool|int|float
    {
        $bool = match (trim($value)) {
            'true', 'True', 'TRUE' => true,
            'false', 'False', 'FALSE' => false,
            default => null,
        };
        $resolved = $bool ?? filter_var($value, FILTER_VALIDATE_INT, FILTER_FLAG_ALLOW_HEX | FILTER_NULL_ON_FAILURE);
        // The hex filter wraps values above PHP_INT_MAX to negative ones, and rejects a sign.
        if (is_int($resolved) && $resolved < 0 && stripos($value, 'x') !== false) {
            return $value;
        }
        if ($resolved !== null) {
            return $resolved;
        }

        // Digits rejected as an int have leading zeros or are too large. `symfony/yaml` gives a
        // string for both, where the float filter would accept them.
        if (preg_match('/^\s*[-+]?\d+\s*$/', $value)) {
            return $value;
        }

        return filter_var($value, FILTER_VALIDATE_FLOAT, FILTER_NULL_ON_FAILURE) ?? $value;
    }

    private function replaceEnvVariablesRecursive(mixed $value): mixed
    {
        if (is_array($value)) {
            foreach ($value as $k => $v) {
                if (($r = $this->replaceEnvVariablesRecursive($v)) !== $v) {
                    $value[$k] = $r;
                }
            }
        }
        if (is_string($value)) {
            $value = $this->replaceEnvVariables($value);
        }

        return $value;
    }
}
