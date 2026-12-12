<?php

declare(strict_types=1);

namespace OpenTelemetry\Config\SDK\Configuration\Internal\Node;

use function array_diff_key;
use function get_object_vars;
use function is_array;
use OpenTelemetry\Config\SDK\Configuration\Internal\Normalization;
use OpenTelemetry\Config\SDK\Configuration\Internal\NormalizationsAware;
use OpenTelemetry\Config\SDK\Configuration\Internal\UnknownKeys;
use Symfony\Component\Config\Definition\BaseNode;

/**
 * @internal
 */
final class ArrayNode extends \Symfony\Component\Config\Definition\ArrayNode implements NormalizationsAware
{
    use NodeTrait {
        preNormalize as private preNormalizeNode;
        normalizeValue as private normalizeValueNode;
    }

    private bool $defaultValueSet = false;
    private mixed $defaultValue = null;
    private bool $allowEmptyValue = true;
    /** @var list<Normalization> */
    private array $normalizations = [];
    private ?UnknownKeys $unknownKeys = null;

    public static function fromNode(\Symfony\Component\Config\Definition\ArrayNode $node): ArrayNode
    {
        $_node = new self($node->getName());
        foreach (get_object_vars($node) as $property => $value) {
            $_node->$property = $value;
        }
        foreach ($_node->children as $child) {
            if ($child instanceof BaseNode) {
                $child->parent = $_node;
            }
        }

        return $_node;
    }

    public function setDefaultValue(mixed $value): void
    {
        $this->defaultValue = $value;
        $this->defaultValueSet = true;
    }

    #[\Override]
    public function hasDefaultValue(): bool
    {
        return $this->defaultValueSet || parent::hasDefaultValue();
    }

    #[\Override]
    public function getDefaultValue(): mixed
    {
        return $this->defaultValueSet
            ? $this->defaultValue
            : parent::getDefaultValue();
    }

    public function setAllowEmptyValue(bool $boolean): void
    {
        $this->allowEmptyValue = $boolean;
    }

    #[\Override]
    public function setNormalizations(array $normalizations): void
    {
        $this->normalizations = $normalizations;
    }

    #[\Override]
    protected function preNormalize(mixed $value): mixed
    {
        foreach ($this->normalizations as $normalization) {
            $value = $normalization->applyToNode($this, $value);
        }

        // Treated as `{}`, so that missing children take their defaults unfinalized. Finalizing a
        // `requiresAtLeastOneElement()` child's `[]` default would fail its minimum count.
        if ($value === null && $this->allowEmptyValue && $this->addIfNotSet && !$this->defaultValueSet && $this->acceptsNull()) {
            return [];
        }

        return $this->preNormalizeNode($value);
    }

    public function setUnknownKeys(UnknownKeys $unknownKeys): void
    {
        $this->unknownKeys = $unknownKeys;
    }

    #[\Override]
    protected function normalizeValue(mixed $value): mixed
    {
        // Nodes that ignore extra keys are left alone: a plugin node keeps them as its provider name.
        if (is_array($value) && !$this->ignoreExtraKeys && $this->unknownKeys?->drops()) {
            foreach (array_diff_key($value, $this->children) as $key => $_) {
                $this->unknownKeys->drop($this->getPath() . '.' . $key);
                unset($value[$key]);
            }
        }

        return $this->normalizeValueNode($value);
    }
}
