<?php

declare(strict_types=1);

namespace OpenTelemetry\API\Configuration;

use function array_is_list;
use function array_key_exists;
use function array_keys;
use function array_map;
use Closure;
use function get_debug_type;
use function is_array;
use function is_bool;
use function is_float;
use function is_int;
use function is_string;
use OpenTelemetry\API\Behavior\Internal\ConfiguredLogger;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use function sprintf;

/**
 * Logs a property of the wrong type at debug, by path and type. The value may be a secret, so it
 * is left out.
 *
 * @experimental
 */
final class ArrayConfigProperties implements ConfigProperties
{
    /**
     * @param array $node parsed mapping node
     * @param string $path path of the node from the root, empty for the root itself
     */
    public function __construct(
        private readonly array $node = [],
        private readonly LoggerInterface $logger = new ConfiguredLogger(),
        private readonly string $path = '',
    ) {
    }

    #[\Override]
    public function get(string $id): mixed
    {
        return null;
    }

    #[\Override]
    public function has(string $name): bool
    {
        return array_key_exists($name, $this->node);
    }

    #[\Override]
    public function getPropertyKeys(): array
    {
        return array_map(strval(...), array_keys($this->node));
    }

    #[\Override]
    public function getString(string $name): ?string
    {
        return $this->read($name, 'string', self::toString(...));
    }

    #[\Override]
    public function getBool(string $name): ?bool
    {
        return $this->read($name, 'bool', self::toBool(...));
    }

    #[\Override]
    public function getInt(string $name): ?int
    {
        return $this->read($name, 'int', self::toInt(...));
    }

    #[\Override]
    public function getFloat(string $name): ?float
    {
        return $this->read($name, 'float', self::toFloat(...));
    }

    #[\Override]
    public function getStringList(string $name): ?array
    {
        return $this->readList($name, 'string', self::toString(...));
    }

    #[\Override]
    public function getBoolList(string $name): ?array
    {
        return $this->readList($name, 'bool', self::toBool(...));
    }

    #[\Override]
    public function getIntList(string $name): ?array
    {
        return $this->readList($name, 'int', self::toInt(...));
    }

    #[\Override]
    public function getFloatList(string $name): ?array
    {
        return $this->readList($name, 'float', self::toFloat(...));
    }

    #[\Override]
    public function getMapping(string $name): ?ConfigProperties
    {
        return $this->read($name, 'mapping', $this->toMapping(...));
    }

    #[\Override]
    public function getMappingList(string $name): ?array
    {
        return $this->readList($name, 'mapping', $this->toMapping(...));
    }

    /**
     * @template T
     * @param Closure(mixed, string): (T|null) $convert
     * @return T|null
     */
    private function read(string $name, string $type, Closure $convert): mixed
    {
        $value = $this->node[$name] ?? null;

        return $value === null ? null : $this->convert($value, $this->pathOf($name), $type, $convert);
    }

    /**
     * @template T
     * @param Closure(mixed, string): (T|null) $convert
     * @return list<T>|null
     */
    private function readList(string $name, string $type, Closure $convert): ?array
    {
        $value = $this->node[$name] ?? null;
        if ($value === null) {
            return null;
        }
        $path = $this->pathOf($name);
        if (!is_array($value) || !array_is_list($value)) {
            $this->logWrongType($path, sprintf('list of %s', $type), $value);

            return null;
        }

        $list = [];
        foreach ($value as $i => $item) {
            $converted = $this->convert($item, sprintf('%s[%d]', $path, $i), $type, $convert);
            if ($converted === null) {
                return null;
            }
            $list[] = $converted;
        }

        return $list;
    }

    /**
     * @template T
     * @param Closure(mixed, string): (T|null) $convert
     * @return T|null
     */
    private function convert(mixed $value, string $path, string $type, Closure $convert): mixed
    {
        $converted = $convert($value, $path);
        if ($converted === null) {
            $this->logWrongType($path, $type, $value);
        }

        return $converted;
    }

    private static function toString(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    private static function toBool(mixed $value): ?bool
    {
        return is_bool($value) ? $value : null;
    }

    private static function toInt(mixed $value): ?int
    {
        return is_int($value) ? $value : null;
    }

    private static function toFloat(mixed $value): ?float
    {
        return is_float($value) || is_int($value) ? (float) $value : null;
    }

    private function toMapping(mixed $value, string $path): ?ConfigProperties
    {
        return is_array($value) && ($value === [] || !array_is_list($value))
            ? new self($value, $this->logger, $path)
            : null;
    }

    private function pathOf(string $name): string
    {
        return $this->path === '' ? $name : sprintf('%s.%s', $this->path, $name);
    }

    private function logWrongType(string $path, string $expected, mixed $value): void
    {
        $this->logger->log(LogLevel::DEBUG, sprintf(
            'Ignoring configuration property "%s": expected %s, got %s',
            $path,
            $expected,
            match (true) {
                !is_array($value) => get_debug_type($value),
                array_is_list($value) => 'list',
                default => 'mapping',
            },
        ));
    }
}
