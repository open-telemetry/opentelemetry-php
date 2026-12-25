<?php

declare(strict_types=1);

namespace OpenTelemetry\Tests\Integration\Config;

use OpenTelemetry\API\Configuration\ArrayConfigProperties;
use OpenTelemetry\API\Configuration\ConfigProperties;
use OpenTelemetry\API\Configuration\Context;
use OpenTelemetry\API\Configuration\Noop\NoopConfigProperties;
use OpenTelemetry\API\Instrumentation\Configuration\General\HttpConfig;
use OpenTelemetry\Config\SDK\Configuration;
use OpenTelemetry\Config\SDK\Configuration\Environment\ArrayEnvSource;
use OpenTelemetry\Config\SDK\Configuration\Environment\EnvSourceReader;
use OpenTelemetry\Config\SDK\Configuration\Internal\ConfigurationLoader;
use OpenTelemetry\Config\SDK\Configuration\Loader\YamlExtensionFileLoader;
use org\bovigo\vfs\vfsStream;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;
use Symfony\Component\Config\FileLocator;

#[CoversNothing]
final class InstrumentationConfigPropertiesTest extends TestCase
{
    /** @var list<array{string, string}> */
    private array $logs = [];

    public function test_instrumentation_without_a_provider_can_read_its_node(): void
    {
        $slim = $this->load(<<<'YAML'
            instrumentation/development:
              php:
                slim:
                  enabled: false
                  excluded_urls: [/health, /ready]
                  client:
                    timeout: 30
            YAML)->getMapping('php')?->getMapping('slim');

        $this->assertNotNull($slim);
        $this->assertSame(['enabled', 'excluded_urls', 'client'], $slim->getPropertyKeys());
        $this->assertFalse($slim->getBool('enabled'));
        $this->assertSame(['/health', '/ready'], $slim->getStringList('excluded_urls'));
        $this->assertSame(30, $slim->getMapping('client')?->getInt('timeout'));
    }

    public function test_node_is_available_beside_typed_configuration(): void
    {
        $config = $this->load(<<<'YAML'
            instrumentation/development:
              general:
                http:
                  server:
                    request_captured_headers: [Accept]
                not_in_the_schema: 1
            YAML);
        $general = $config->getMapping('general');

        $this->assertInstanceOf(HttpConfig::class, $config->get(HttpConfig::class));
        $this->assertNotNull($general);
        $this->assertSame(['Accept'], $general->getMapping('http')?->getMapping('server')?->getStringList('request_captured_headers'));
        $this->assertSame(1, $general->getInt('not_in_the_schema'));
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/configuration/api.md#get-instrumentation-config
     */
    #[DataProvider('absentProvider')]
    public function test_absent_node_is_empty(string $yaml): void
    {
        $this->assertSame([], $this->load($yaml)->getPropertyKeys());
        $this->assertSame([], $this->logs);
    }

    public static function absentProvider(): iterable
    {
        yield 'missing' => [''];
        yield 'null' => ['instrumentation/development:'];
        yield 'empty' => ['instrumentation/development: {}'];
    }

    #[DataProvider('notAMappingProvider')]
    public function test_node_that_is_not_a_mapping_is_empty_with_a_warning(string $yaml): void
    {
        $this->assertSame([], $this->load($yaml)->getPropertyKeys());
        $this->assertCount(1, $this->logs);
        $this->assertSame(LogLevel::WARNING, $this->logs[0][0]);
        $this->assertStringContainsString('instrumentation/development', $this->logs[0][1]);
    }

    public static function notAMappingProvider(): iterable
    {
        yield 'scalar' => ['instrumentation/development: foo'];
        yield 'true' => ['instrumentation/development: true'];
        yield 'list' => ['instrumentation/development: [a]'];
    }

    #[DataProvider('nestedNotAMappingProvider')]
    public function test_nested_node_that_is_not_a_mapping_is_logged(string $yaml, string $name): void
    {
        $this->load("instrumentation/development:\n  " . $yaml);

        $this->assertCount(1, $this->warnings());
        $this->assertStringContainsString($name, $this->warnings()[0]);
    }

    public static function nestedNotAMappingProvider(): iterable
    {
        yield 'php true' => ['php: true', 'instrumentation/development.php'];
        yield 'general true' => ['general: true', 'instrumentation/development.general'];
        yield 'general list' => ['general: [a]', 'instrumentation/development.general'];
        yield 'http true' => ['general: {http: true}', 'instrumentation/development.general.http'];
        yield 'http list' => ['general: {http: [a]}', 'instrumentation/development.general.http'];
        yield 'http client list' => ['general: {http: {client: [a]}}', 'instrumentation/development.general.http.client'];
        yield 'semconv list' => ['general: {db: {semconv: [a]}}', 'instrumentation/development.general.db.semconv'];
        yield 'sanitization list true' => ['general: {sanitization: {url: {sensitive_query_parameters: true}}}', 'instrumentation/development.general.sanitization.url.sensitive_query_parameters'];
        yield 'sanitization url list' => ['general: {sanitization: {url: [a]}}', 'instrumentation/development.general.sanitization.url'];
    }

    public function test_empty_nested_nodes_are_not_logged(): void
    {
        $this->load(<<<'YAML'
            instrumentation/development:
              php: {}
              general:
                http: {}
                db:
                sanitization: []
            YAML);

        $this->assertSame([], $this->logs);
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/configuration/data-model.md#environment-variable-substitution
     */
    #[DataProvider('substitutionProvider')]
    public function test_type_is_resolved_after_substitution(string $value, string $accessor, mixed $expected): void
    {
        $php = $this->load(<<<YAML
            instrumentation/development:
              php:
                key: $value
                list: [$value]
            YAML)->getMapping('php');

        $this->assertSame($expected, $php?->{$accessor}('key'));
        $this->assertSame([$expected], $php?->{$accessor . 'List'}('list'));
    }

    public static function substitutionProvider(): iterable
    {
        yield 'string' => ['${STRING_VALUE}', 'getString', 'value'];
        yield 'bool' => ['${BOOL_VALUE}', 'getBool', true];
        yield 'bool from default' => ['${UNDEFINED:-False}', 'getBool', false];
        yield 'YAML 1.1 bool' => ['${UNDEFINED:-yes}', 'getString', 'yes'];
        yield 'int' => ['${INT_VALUE}', 'getInt', 1];
        yield 'padded bool' => ['${PADDED_BOOL}', 'getBool', false];
        yield 'padded int' => ['${PADDED_INT}', 'getInt', 5];
        yield 'largest hex int' => ['${UNDEFINED:-0x7fffffffffffffff}', 'getInt', PHP_INT_MAX];
        yield 'hex too large for an int' => ['${UNDEFINED:-0xffffffffffffffff}', 'getString', '0xffffffffffffffff'];
        yield 'zero' => ['${UNDEFINED:-0}', 'getInt', 0];
        yield 'negative int' => ['${UNDEFINED:--5}', 'getInt', -5];
        yield 'hex' => ['${HEX_VALUE}', 'getInt', 0xdeadbeef];
        yield 'float' => ['${FLOAT_VALUE}', 'getFloat', 1.1];
        yield 'exponent' => ['${UNDEFINED:-1e3}', 'getFloat', 1000.0];
        yield 'too large for an int' => ['${UNDEFINED:-99999999999999999999}', 'getString', '99999999999999999999'];
        yield 'leading zero' => ['${UNDEFINED:-007}', 'getString', '007'];
        yield 'null literal' => ['${UNDEFINED:-null}', 'getString', 'null'];
        yield 'octal' => ['${UNDEFINED:-0o17}', 'getString', '0o17'];
        yield 'infinity' => ['${UNDEFINED:-.inf}', 'getString', '.inf'];
        yield 'part of a string' => ['v${INT_VALUE}', 'getString', 'v1'];
        yield 'joined into an int' => ['${INT_VALUE}0', 'getInt', 10];
        yield 'escaped' => ['$${INT_VALUE}', 'getString', '${INT_VALUE}'];
        yield 'quoted without a substitution' => ['"1"', 'getString', '1'];
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/configuration/data-model.md#environment-variable-substitution
     */
    public function test_undefined_variable_is_null(): void
    {
        $php = $this->load(<<<'YAML'
            instrumentation/development:
              php:
                key: ${UNDEFINED}
            YAML)->getMapping('php');

        $this->assertNotNull($php);
        $this->assertTrue($php->has('key'));
        $this->assertNull($php->getString('key'));
    }

    /**
     * A language may add its own substitution prefixes, which this SDK can't resolve.
     */
    public function test_other_languages_are_dropped_without_substitution(): void
    {
        $config = $this->load(<<<'YAML'
            instrumentation/development:
              php:
                slim: {}
              java:
                agent:
                  name: ${sys:otel.service.name}
            YAML);

        $this->assertSame(['php'], $config->getPropertyKeys());
        $this->assertSame([], $this->warnings());
    }

    public function test_node_survives_invalid_typed_configuration(): void
    {
        $config = $this->load(self::INVALID_HTTP);

        $this->assertTrue($config->getMapping('php')?->getMapping('slim')?->getBool('enabled'));
        $this->assertNull($config->get(HttpConfig::class));
        $this->assertCount(1, $this->warnings());
        $this->assertStringContainsString('request_captured_headers', $this->warnings()[0]);
    }

    public function test_create_keeps_the_node_when_typed_configuration_is_invalid(): void
    {
        $config = $this->parse("log_level: fatal\n" . self::INVALID_HTTP)
            ->create()
            ->build()
            ->getConfigProvider()
            ->getInstrumentationConfig();

        $this->assertNotInstanceOf(NoopConfigProperties::class, $config);
        $this->assertTrue($config->getMapping('php')?->getMapping('slim')?->getBool('enabled'));
    }

    public function test_invalid_substitution_costs_only_the_accessors(): void
    {
        $config = $this->load(<<<'YAML'
            instrumentation/development:
              general:
                http:
                  client:
                    request_captured_headers: [X-Request-Id]
              php:
                slim:
                  connections:
                    - dsn: mysql://user:s3cret@${db.host}/x
            YAML);

        $this->assertInstanceOf(HttpConfig::class, $config->get(HttpConfig::class));
        $this->assertSame([], $config->getPropertyKeys());
        $this->assertCount(1, $this->warnings());
        $this->assertStringContainsString('instrumentation/development.php.slim.connections.0.dsn', $this->warnings()[0]);
        $this->assertStringNotContainsString('s3cret', $this->warnings()[0]);
    }

    public function test_missing_provider_is_logged_at_debug(): void
    {
        $this->load(<<<'YAML'
            instrumentation/development:
              php:
                slim: {}
            YAML);

        $this->assertCount(1, $this->logs);
        $this->assertSame(LogLevel::DEBUG, $this->logs[0][0]);
        $this->assertStringContainsString('Ignoring "php" entry "slim"', $this->logs[0][1]);
    }

    public function test_wrong_type_is_logged_with_its_path(): void
    {
        $slim = $this->load(<<<'YAML'
            instrumentation/development:
              php:
                slim:
                  enabled: "yes"
            YAML)->getMapping('php')?->getMapping('slim');

        $this->assertNull($slim?->getBool('enabled'));
        $this->assertContains([LogLevel::DEBUG, 'Ignoring configuration property "php.slim.enabled": expected bool, got string'], $this->logs);
    }

    /**
     * ext-yaml parses YAML 1.1, and the accessors return what the parser gives them.
     */
    #[RequiresPhpExtension('yaml')]
    public function test_values_parsed_by_ext_yaml(): void
    {
        // ext-yaml can't read from a stream wrapper.
        $file = sys_get_temp_dir() . '/' . uniqid('otel-config-', true) . '.yaml';
        file_put_contents($file, <<<'YAML'
            enabled: yes
            on: a
            big: 99999999999999999999
            YAML);
        $loader = new ConfigurationLoader(null);

        try {
            (new YamlExtensionFileLoader($loader, new FileLocator()))->load($file);
        } finally {
            unlink($file);
        }
        $properties = new ArrayConfigProperties($loader->getConfigurations()[0]);

        $this->assertTrue($properties->getBool('enabled'));
        $this->assertSame(['enabled', '1', 'big'], $properties->getPropertyKeys());
        $this->assertSame(PHP_INT_MAX, $properties->getInt('big'));
    }

    private const INVALID_HTTP = <<<'YAML'
        instrumentation/development:
          php:
            slim:
              enabled: true
          general:
            http:
              client:
                request_captured_headers:
                  - Content-Type: text/plain
        YAML;

    private function load(string $yaml): ConfigProperties
    {
        $logger = new class($this->logs) extends AbstractLogger {
            /** @param list<array{string, string}> $logs */
            public function __construct(private array &$logs)
            {
            }

            #[\Override]
            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->logs[] = [(string) $level, (string) $message];
            }
        };

        return $this->parse($yaml)->getInstrumentationConfig((new Context())->withLogger($logger));
    }

    private function parse(string $yaml): Configuration
    {
        $file = vfsStream::newFile('otel.yaml')
            ->at(vfsStream::setup())
            ->setContent("file_format: '1.0'\n" . $yaml)
            ->url();

        return Configuration::parseFile($file, envReader: new EnvSourceReader([new ArrayEnvSource([
            'STRING_VALUE' => 'value',
            'BOOL_VALUE' => 'true',
            'INT_VALUE' => '1',
            'HEX_VALUE' => '0xdeadbeef',
            'FLOAT_VALUE' => '1.1',
            'PADDED_BOOL' => 'false ',
            'PADDED_INT' => ' 5 ',
        ])]));
    }

    /**
     * @return list<string>
     */
    private function warnings(): array
    {
        return array_column(array_filter($this->logs, static fn (array $log): bool => $log[0] === LogLevel::WARNING), 1);
    }
}
