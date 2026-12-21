<?php

declare(strict_types=1);

namespace OpenTelemetry\Tests\Unit\SDK\Common\Configuration;

use Generator;
use OpenTelemetry\API\Behavior\Internal\Logging;
use OpenTelemetry\API\Behavior\Internal\LogWriter\LogWriterInterface;
use OpenTelemetry\SDK\Common\Configuration\Configuration;
use OpenTelemetry\SDK\Common\Configuration\Defaults;
use OpenTelemetry\SDK\Common\Configuration\KnownValues;
use OpenTelemetry\SDK\Common\Configuration\Variables;
use OpenTelemetry\SDK\Common\Configuration\VariableTypes;
use OpenTelemetry\Tests\TestState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;
use UnexpectedValueException;

#[CoversClass(Configuration::class)]
class ConfigurationTest extends TestCase
{
    use TestState;

    private const ALLOW_EMPTY = [
        VariableTypes::LIST,
        VariableTypes::MAP,
        VariableTypes::MIXED,
    ];

    private const METHOD_NAMES = [
        VariableTypes::STRING => ['getString'],
        VariableTypes::BOOL => ['getBoolean'],
        VariableTypes::INTEGER => ['getInt'],
        VariableTypes::FLOAT => ['getFloat'],
        VariableTypes::RATIO => ['getRatio'],
        VariableTypes::ENUM => ['getEnum'],
        VariableTypes::LIST => ['getList'],
        VariableTypes::MAP => ['getMap'],
        VariableTypes::MIXED => ['getMixed'],
    ];

    private const TYPES = [
        VariableTypes::STRING => [Variables::OTEL_SERVICE_NAME],
        VariableTypes::BOOL => [Variables::OTEL_EXPORTER_OTLP_INSECURE],
        VariableTypes::INTEGER => [Variables::OTEL_BSP_MAX_QUEUE_SIZE],
        VariableTypes::ENUM => [Variables::OTEL_LOG_LEVEL],
        VariableTypes::LIST => [Variables::OTEL_PROPAGATORS],
        VariableTypes::MAP => [Variables::OTEL_RESOURCE_ATTRIBUTES],
        VariableTypes::MIXED => [Variables::OTEL_TRACES_SAMPLER_ARG],
    ];

    private const USER_VALUES = [
        VariableTypes::STRING => ['foo', 'foo'],
        VariableTypes::BOOL => ['true', true],
        VariableTypes::INTEGER => ['42', 42],
        VariableTypes::ENUM => ['val1', 'val1'],
        VariableTypes::LIST => [['val1', 'val2'], ['val1','val2']],
        VariableTypes::MAP => [['var1' => 'val1', 'var2' => 'val2'], ['var1'=>'val1','var2'=>'val2']],
        VariableTypes::MIXED => ['foo', 'foo'],
    ];

    private const USER_ENV_VALUES = [
        VariableTypes::STRING => ['foo', 'foo'],
        VariableTypes::BOOL => ['true', true],
        VariableTypes::INTEGER => ['42', 42],
        VariableTypes::ENUM => ['debug', 'debug'],
        VariableTypes::LIST => ['val1,val2', ['val1','val2']],
        VariableTypes::MAP => ['var1=val1,var2=val2', ['var1'=>'val1','var2'=>'val2']],
        VariableTypes::MIXED => ['foo', 'foo'],
    ];

    private const LIBRARY_DEFAULTS = [
        VariableTypes::STRING => [Variables::OTEL_EXPORTER_OTLP_ENDPOINT, 'http://localhost:4318'],
        VariableTypes::BOOL => [Variables::OTEL_EXPORTER_OTLP_INSECURE, false],
        VariableTypes::INTEGER => [Variables::OTEL_BSP_MAX_QUEUE_SIZE, 2048],
        VariableTypes::ENUM => [Variables::OTEL_LOG_LEVEL, 'info'],
        VariableTypes::LIST => [Variables::OTEL_PROPAGATORS, ['tracecontext', 'baggage']],
    ];

    private const DEFAULT_VALUES = [
        'log level' => [Variables::OTEL_LOG_LEVEL, Defaults::OTEL_LOG_LEVEL],
        'attribute count limit' => [Variables::OTEL_ATTRIBUTE_COUNT_LIMIT, Defaults::OTEL_ATTRIBUTE_COUNT_LIMIT],
        'metrics exemplar filter' => [Variables::OTEL_METRICS_EXEMPLAR_FILTER, Defaults::OTEL_METRICS_EXEMPLAR_FILTER],
        'trace exporter' => [Variables::OTEL_PHP_TRACES_PROCESSOR, Defaults::OTEL_PHP_TRACES_PROCESSOR],
    ];

    private const NO_DEFAULTS = [
        VariableTypes::STRING => [Variables::OTEL_SERVICE_NAME],
        VariableTypes::ENUM => [Variables::OTEL_EXPORTER_OTLP_COMPRESSION],
        VariableTypes::MAP => [Variables::OTEL_EXPORTER_OTLP_HEADERS],
        VariableTypes::MIXED => [Variables::OTEL_TRACES_SAMPLER_ARG],
    ];

    private const KNOWN_VALUES = [
        'log level' => [Variables::OTEL_LOG_LEVEL, KnownValues::OTEL_LOG_LEVEL],
        'trace sampler' => [Variables::OTEL_TRACES_SAMPLER, KnownValues::OTEL_TRACES_SAMPLER],
        'trace processor' => [Variables::OTEL_PHP_TRACES_PROCESSOR, KnownValues::OTEL_PHP_TRACES_PROCESSOR],
        'metrics exemplar filter' => [Variables::OTEL_METRICS_EXEMPLAR_FILTER, KnownValues::OTEL_METRICS_EXEMPLAR_FILTER],
    ];

    public function test_has_variable_from_environment(): void
    {
        $this->assertFalse(Configuration::has('FOO_VAR'));
        $this->setEnvironmentVariable('FOO_VAR', 'FOO');
        $this->assertTrue(Configuration::has('FOO_VAR'));
    }

    public function test_integer_get(): void
    {
        $this->setEnvironmentVariable('OTEL_FOO', '100');
        $value = Configuration::getInt('OTEL_FOO', 999);
        $this->assertSame(100, $value);
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/configuration/sdk-environment-variables.md#numeric
     */
    public function test_invalid_integer_uses_default(): void
    {
        $this->expectWarning('Invalid integer value "foo" for OTEL_FOO');
        $this->setEnvironmentVariable('OTEL_FOO', 'foo');

        $this->assertSame(99, Configuration::getInt('OTEL_FOO', 99));
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/configuration/common.md#duration
     */
    public function test_negative_integer_uses_library_default(): void
    {
        $this->expectWarning('Out of range value "-1" for OTEL_BSP_SCHEDULE_DELAY');
        $this->setEnvironmentVariable(Variables::OTEL_BSP_SCHEDULE_DELAY, '-1');

        $this->assertSame(Defaults::OTEL_BSP_SCHEDULE_DELAY, Configuration::getInt(Variables::OTEL_BSP_SCHEDULE_DELAY));
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/configuration/common.md#numeric
     */
    public function test_zero_batch_size_uses_library_default(): void
    {
        $this->expectWarning('Out of range value "0" for OTEL_BSP_MAX_EXPORT_BATCH_SIZE');
        $this->setEnvironmentVariable(Variables::OTEL_BSP_MAX_EXPORT_BATCH_SIZE, '0');

        $this->assertSame(Defaults::OTEL_BSP_MAX_EXPORT_BATCH_SIZE, Configuration::getInt(Variables::OTEL_BSP_MAX_EXPORT_BATCH_SIZE));
    }

    public function test_integer_above_maximum_uses_library_default(): void
    {
        $this->expectWarning('Out of range value "2147483648" for OTEL_BSP_SCHEDULE_DELAY');
        $this->setEnvironmentVariable(Variables::OTEL_BSP_SCHEDULE_DELAY, '2147483648');

        $this->assertSame(Defaults::OTEL_BSP_SCHEDULE_DELAY, Configuration::getInt(Variables::OTEL_BSP_SCHEDULE_DELAY));
    }

    public function test_integer_at_maximum_is_kept(): void
    {
        $this->setEnvironmentVariable(Variables::OTEL_BSP_SCHEDULE_DELAY, '2147483647');

        $this->assertSame(2147483647, Configuration::getInt(Variables::OTEL_BSP_SCHEDULE_DELAY));
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/configuration/common.md#timeout
     */
    public function test_zero_timeout_is_kept(): void
    {
        $this->setEnvironmentVariable(Variables::OTEL_EXPORTER_OTLP_TIMEOUT, '0');

        $this->assertSame(0, Configuration::getInt(Variables::OTEL_EXPORTER_OTLP_TIMEOUT));
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/configuration/common.md#numeric
     */
    public function test_negative_nullable_int_returns_null(): void
    {
        $this->expectWarning('Out of range value "-5" for OTEL_BSP_MAX_QUEUE_SIZE');
        $this->setEnvironmentVariable(Variables::OTEL_BSP_MAX_QUEUE_SIZE, '-5');

        $this->assertNull(Configuration::getNullableInt(Variables::OTEL_BSP_MAX_QUEUE_SIZE));
    }

    public function test_negative_integer_without_known_type_is_kept(): void
    {
        $this->setEnvironmentVariable('OTEL_FOO', '-5');

        $this->assertSame(-5, Configuration::getInt('OTEL_FOO'));
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/configuration/sdk-environment-variables.md#numeric
     */
    public function test_invalid_integer_uses_library_default(): void
    {
        $this->expectWarning('Invalid integer value "abc" for OTEL_ATTRIBUTE_COUNT_LIMIT');
        $this->setEnvironmentVariable(Variables::OTEL_ATTRIBUTE_COUNT_LIMIT, 'abc');

        $this->assertSame(Defaults::OTEL_ATTRIBUTE_COUNT_LIMIT, Configuration::getInt(Variables::OTEL_ATTRIBUTE_COUNT_LIMIT));
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/configuration/sdk-environment-variables.md#numeric
     */
    public function test_invalid_integer_without_default_throws_exception(): void
    {
        $this->expectWarning('Invalid integer value "foo" for OTEL_FOO');
        $this->setEnvironmentVariable('OTEL_FOO', 'foo');

        $this->expectException(UnexpectedValueException::class);
        Configuration::getInt('OTEL_FOO');
    }

    public function test_float_get(): void
    {
        $this->setEnvironmentVariable('OTEL_FOO', '1.5');

        $this->assertSame(1.5, Configuration::getFloat('OTEL_FOO', 9.9));
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/configuration/sdk-environment-variables.md#numeric
     */
    public function test_invalid_float_uses_default(): void
    {
        $this->expectWarning('Invalid float value "foo" for OTEL_FOO');
        $this->setEnvironmentVariable('OTEL_FOO', 'foo');

        $this->assertSame(9.9, Configuration::getFloat('OTEL_FOO', 9.9));
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/configuration/sdk-environment-variables.md#numeric
     */
    public function test_invalid_non_scalar_integer_uses_default(): void
    {
        $this->expectWarning('Invalid integer value "array" for OTEL_FOO');
        $_SERVER['OTEL_FOO'] = ['foo'];

        try {
            $this->assertSame(99, Configuration::getInt('OTEL_FOO', 99));
        } finally {
            unset($_SERVER['OTEL_FOO']);
        }
    }

    public function test_nullable_int(): void
    {
        $this->setEnvironmentVariable('OTEL_FOO', '42');

        $this->assertSame(42, Configuration::getNullableInt('OTEL_FOO'));
    }

    public function test_nullable_int_ignores_library_default(): void
    {
        $this->assertNull(Configuration::getNullableInt(Variables::OTEL_ATTRIBUTE_COUNT_LIMIT));
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/configuration/sdk-environment-variables.md#numeric
     */
    public function test_invalid_nullable_int_returns_null(): void
    {
        $this->expectWarning('Invalid integer value "abc" for OTEL_ATTRIBUTE_COUNT_LIMIT');
        $this->setEnvironmentVariable(Variables::OTEL_ATTRIBUTE_COUNT_LIMIT, 'abc');

        $this->assertNull(Configuration::getNullableInt(Variables::OTEL_ATTRIBUTE_COUNT_LIMIT));
    }

    public function test_nullable_float(): void
    {
        $this->setEnvironmentVariable('OTEL_FOO', '1.5');

        $this->assertSame(1.5, Configuration::getNullableFloat('OTEL_FOO'));
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/configuration/sdk-environment-variables.md#numeric
     */
    public function test_invalid_nullable_float_returns_null(): void
    {
        $this->expectWarning('Invalid float value "foo" for OTEL_FOO');
        $this->setEnvironmentVariable('OTEL_FOO', 'foo');

        $this->assertNull(Configuration::getNullableFloat('OTEL_FOO'));
    }

    private function expectWarning(string $message): void
    {
        $logWriter = $this->createMock(LogWriterInterface::class);
        $logWriter->expects($this->once())
            ->method('write')
            ->with(LogLevel::WARNING, $this->stringContains($message), $this->anything());
        Logging::setLogWriter($logWriter);
    }

    public function environment_variables_integer_uses_default_if_env_var_not_defined(): void
    {
        $this->assertSame(20, Configuration::getInt('OTEL_FOO', 20));
    }

    public function test_string_get(): void
    {
        $this->setEnvironmentVariable('OTEL_FOO', 'foo');
        $value = Configuration::getString('OTEL_FOO', 'bar');
        $this->assertSame('foo', $value);
    }

    /**
     * The SDK MUST interpret an empty value of an environment variable the same way as when the variable is unset
     */
    #[DataProvider('emptyProvider')]
    public function test_string_uses_default_when_empty_value(?string $input): void
    {
        $this->setEnvironmentVariable('OTEL_FOO', $input);
        $value = Configuration::getString('OTEL_FOO', 'bar');
        $this->assertSame('bar', $value);
    }

    #[DataProvider('emptyProvider')]
    public function test_int_uses_default_when_empty_value(?string $input): void
    {
        $this->setEnvironmentVariable('OTEL_FOO', $input);
        $value = Configuration::getInt('OTEL_FOO', 99);
        $this->assertSame(99, $value);
    }

    #[DataProvider('emptyProvider')]
    public function test_bool_uses_default_when_empty_value(?string $input): void
    {
        $this->setEnvironmentVariable('OTEL_FOO', $input);
        $value = Configuration::getBoolean('OTEL_FOO', true);
        $this->assertTrue($value);
    }

    public static function emptyProvider(): array
    {
        return [
            'no value' => [null],
            'empty string' => [''],
        ];
    }

    #[DataProvider('booleanProvider')]
    public function test_bool_get(string $input, bool $default, bool $expected): void
    {
        $this->setEnvironmentVariable('OTEL_BOOL', $input);
        $this->assertSame($expected, Configuration::getBoolean('OTEL_BOOL', $default));
    }

    public static function booleanProvider(): array
    {
        return [
            'false' => ['false', true, false],
            'true' => ['true', false, true],
            'TRUE' => ['TRUE', false, true],
            'FALSE' => ['FALSE', true, false],
        ];
    }

    public function test_list_get(): void
    {
        $this->setEnvironmentVariable('OTEL_LIST', 'a,b,c');
        $this->assertSame(['a', 'b', 'c'], Configuration::getList('OTEL_LIST'));
    }

    public function test_map_get(): void
    {
        $this->setEnvironmentVariable('OTEL_MAP', 'a=b,c=d');
        $this->assertSame(['a'=>'b', 'c'=>'d'], Configuration::getMap('OTEL_MAP'));
    }

    public function test_percent_encoded_map_get(): void
    {
        $this->setEnvironmentVariable('OTEL_MAP', 'a%3Db=c+d%20e');
        $this->assertSame(['a=b' => 'c+d e'], Configuration::getPercentEncodedMap('OTEL_MAP'));
        $this->assertSame(['a%3Db' => 'c+d e'], Configuration::getPercentEncodedMap('OTEL_MAP', decodeKeys: false));
    }

    public function test_percent_encoded_map_get_unset_is_empty(): void
    {
        $this->setEnvironmentVariable('OTEL_MAP', null);
        $this->assertSame([], Configuration::getPercentEncodedMap('OTEL_MAP'));
    }

    public function test_percent_encoded_map_get_rejects_other_types(): void
    {
        $this->expectException(UnexpectedValueException::class);

        Configuration::getPercentEncodedMap(Variables::OTEL_SERVICE_NAME);
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/configuration/sdk-environment-variables.md#enum
     */
    public function test_enum_get(): void
    {
        $this->setEnvironmentVariable('OTEL_ENUM', 'Foo_BAR');
        $this->assertSame('foo_bar', Configuration::getEnum('OTEL_ENUM'));
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/configuration/sdk-environment-variables.md#enum
     */
    public function test_unknown_enum_uses_library_default(): void
    {
        $this->expectWarning('Unknown value "not-a-sampler" for OTEL_TRACES_SAMPLER, using default "parentbased_always_on"');
        $this->setEnvironmentVariable(Variables::OTEL_TRACES_SAMPLER, 'not-a-sampler');

        $this->assertSame(Defaults::OTEL_TRACES_SAMPLER, Configuration::getEnum(Variables::OTEL_TRACES_SAMPLER));
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/configuration/sdk-environment-variables.md#enum
     */
    public function test_unknown_enum_uses_default(): void
    {
        $this->expectWarning('Unknown value "foo" for OTEL_EXPORTER_OTLP_COMPRESSION, using default "none"');
        $this->setEnvironmentVariable(Variables::OTEL_EXPORTER_OTLP_COMPRESSION, 'foo');

        $this->assertSame('none', Configuration::getEnum(Variables::OTEL_EXPORTER_OTLP_COMPRESSION, 'none'));
    }

    /**
     * An unknown value is treated as unset, so without any default it throws like an unset variable.
     */
    public function test_unknown_enum_without_default_throws(): void
    {
        $this->setEnvironmentVariable(Variables::OTEL_EXPORTER_OTLP_TRACES_COMPRESSION, 'foo');

        $this->expectException(UnexpectedValueException::class);
        Configuration::getEnum(Variables::OTEL_EXPORTER_OTLP_TRACES_COMPRESSION);
    }

    public function test_unknown_enum_falls_through_to_next_source(): void
    {
        $this->expectWarning('Unknown value "not-a-sampler" for OTEL_TRACES_SAMPLER, ignoring it');
        $this->setEnvironmentVariable(Variables::OTEL_TRACES_SAMPLER, 'not-a-sampler');
        $this->addConfigurationSource(Variables::OTEL_TRACES_SAMPLER, 'ALWAYS_OFF');

        $this->assertSame('always_off', Configuration::getEnum(Variables::OTEL_TRACES_SAMPLER));
    }

    public function test_same_unknown_enum_in_two_sources_warns_once(): void
    {
        $this->expectWarning('Unknown value "not-a-sampler" for OTEL_TRACES_SAMPLER, using default "parentbased_always_on"');
        $this->setEnvironmentVariable(Variables::OTEL_TRACES_SAMPLER, 'not-a-sampler');
        $this->addConfigurationSource(Variables::OTEL_TRACES_SAMPLER, 'NOT-A-SAMPLER');

        $this->assertSame(Defaults::OTEL_TRACES_SAMPLER, Configuration::getEnum(Variables::OTEL_TRACES_SAMPLER));
    }

    public function test_unknown_enum_in_every_source_uses_default(): void
    {
        $messages = [];
        $logWriter = $this->createMock(LogWriterInterface::class);
        $logWriter->method('write')->willReturnCallback(function ($level, string $message) use (&$messages): void {
            $messages[] = $message;
        });
        Logging::setLogWriter($logWriter);
        $this->setEnvironmentVariable(Variables::OTEL_EXPORTER_OTLP_COMPRESSION, 'foo');
        $this->addConfigurationSource(Variables::OTEL_EXPORTER_OTLP_COMPRESSION, 'bar');

        $this->assertSame('none', Configuration::getEnum(Variables::OTEL_EXPORTER_OTLP_COMPRESSION, 'none'));
        $this->assertCount(2, $messages);
        $this->assertStringContainsString('Unknown value "foo" for OTEL_EXPORTER_OTLP_COMPRESSION, ignoring it', $messages[0]);
        $this->assertStringContainsString('Unknown value "bar" for OTEL_EXPORTER_OTLP_COMPRESSION, using default "none"', $messages[1]);
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/configuration/sdk-environment-variables.md#enum
     */
    #[DataProvider('knownEnumValueProvider')]
    public function test_known_enum_does_not_log_warning(string $variable, string $value): void
    {
        $logWriter = $this->createMock(LogWriterInterface::class);
        $logWriter->expects($this->never())->method('write');
        Logging::setLogWriter($logWriter);
        $this->setEnvironmentVariable($variable, $value);

        $this->assertSame(strtolower($value), Configuration::getEnum($variable));
    }

    public static function knownEnumValueProvider(): array
    {
        return [
            'upper case sampler' => [Variables::OTEL_TRACES_SAMPLER, 'ALWAYS_OFF'],
            'log level none' => [Variables::OTEL_LOG_LEVEL, 'none'],
            'ndjson protocol' => [Variables::OTEL_EXPORTER_OTLP_PROTOCOL, 'http/ndjson'],
            'deflate compression' => [Variables::OTEL_EXPORTER_OTLP_COMPRESSION, 'deflate'],
            'brotli compression' => [Variables::OTEL_EXPORTER_OTLP_COMPRESSION, 'br'],
            'compression list' => [Variables::OTEL_EXPORTER_OTLP_COMPRESSION, 'gzip, br'],
            'low_memory temporality' => [Variables::OTEL_EXPORTER_OTLP_METRICS_TEMPORALITY_PREFERENCE, 'low_memory'],
            'histogram aggregation' => [Variables::OTEL_EXPORTER_OTLP_METRICS_DEFAULT_HISTOGRAM_AGGREGATION, 'base2_exponential_bucket_histogram'],
        ];
    }

    public function test_enum_without_known_values_is_not_checked(): void
    {
        $logWriter = $this->createMock(LogWriterInterface::class);
        $logWriter->expects($this->never())->method('write');
        Logging::setLogWriter($logWriter);
        $this->setEnvironmentVariable('OTEL_ENUM', 'anything');

        $this->assertSame('anything', Configuration::getEnum('OTEL_ENUM', 'other'));
    }

    public function test_ratio_get(): void
    {
        $this->setEnvironmentVariable('OTEL_RATIO', '0.5');
        $this->assertSame(0.5, Configuration::getRatio('OTEL_RATIO'));
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/configuration/common.md#numeric
     */
    public function test_invalid_ratio_uses_default(): void
    {
        $this->expectWarning('Invalid ratio value "2" for OTEL_RATIO');
        $this->setEnvironmentVariable('OTEL_RATIO', '2');

        $this->assertSame(0.5, Configuration::getRatio('OTEL_RATIO', 0.5));
    }

    #[DataProvider('userEnvValueProvider')]
    public function test_return_user_env_vars(string $methodName, string $variable, string $value, $result): void
    {
        $this->setEnvironmentVariable($variable, $value);

        $this->assertSame(
            $result,
            call_user_func([Configuration::class, $methodName], $variable)
        );
    }

    #[DataProvider('userValueProvider')]
    public function test_return_user_default_value(string $methodName, string $variable, $defaultValue, $result): void
    {
        $this->assertSame(
            $result,
            call_user_func([Configuration::class, $methodName], $variable, $defaultValue)
        );
    }

    #[DataProvider('libraryDefaultValueProvider')]
    public function test_return_library_default_value(string $methodName, string $variable, $result): void
    {
        $this->assertSame(
            $result,
            call_user_func([Configuration::class, $methodName], $variable)
        );
    }

    #[DataProvider('nonEmptyMethodNameProvider')]
    public function test_no_value_throws_exception(string $methodName): void
    {
        $this->expectException(UnexpectedValueException::class);

        call_user_func([Configuration::class, $methodName], 'FOO_BAR_' . $methodName);
    }

    #[DataProvider('invalidTypeProvider')]
    public function test_invalid_type_throws_exception(string $methodName, string $variable): void
    {
        $this->expectException(UnexpectedValueException::class);

        call_user_func([Configuration::class, $methodName], $variable);
    }

    #[DataProvider('noDefaultProvider')]
    public function test_null_result_throws_exception(string $methodName, string $variable): void
    {
        $this->expectException(UnexpectedValueException::class);

        call_user_func([Configuration::class, $methodName], $variable);
    }

    public static function userValueProvider(): Generator
    {
        foreach (self::USER_VALUES as $varType => $values) {
            [$default, $result] = $values;

            yield $varType => [
                self::METHOD_NAMES[$varType][0],
                self::TYPES[$varType][0],
                $default,
                $result,
            ];
        }
    }

    public static function userEnvValueProvider(): Generator
    {
        foreach (self::USER_ENV_VALUES as $varType => $values) {
            [$default, $result] = $values;

            yield $varType => [
                self::METHOD_NAMES[$varType][0],
                self::TYPES[$varType][0],
                $default,
                $result,
            ];
        }
    }

    public static function libraryDefaultValueProvider(): Generator
    {
        foreach (self::LIBRARY_DEFAULTS as $varType => $values) {
            [$variable, $result] = $values;

            yield $varType => [
                self::METHOD_NAMES[$varType][0],
                $variable,
                $result,
            ];
        }
    }

    public static function nonEmptyMethodNameProvider(): Generator
    {
        foreach (self::METHOD_NAMES as $varType => $names) {
            if (in_array($varType, self::ALLOW_EMPTY)) {
                continue;
            }

            yield $varType => $names;
        }
    }

    public static function invalidTypeProvider(): Generator
    {
        foreach (self::METHOD_NAMES as $varType => $names) {
            if ($varType === VariableTypes::MIXED) {
                continue;
            }
            $methodName = $names[0];
            foreach (self::TYPES as $methodType => $types) {
                if ($varType === $methodType || $methodType === VariableTypes::MIXED) {
                    continue;
                }
                $variableName = $types[0];

                yield sprintf('%s - %s', $varType, $methodType) => [$methodName, $variableName];
            }
        }
    }

    public static function noDefaultProvider(): Generator
    {
        foreach (self::NO_DEFAULTS as $varType => $values) {
            if (in_array($varType, self::ALLOW_EMPTY)) {
                continue;
            }

            yield $varType => [self::METHOD_NAMES[$varType][0], $values[0]];
        }
    }

    public function test_default_ratio_for_non_existent_variable(): void
    {
        $value = Configuration::getRatio('not-set', 0);
        $this->assertSame(0.0, $value);
    }

    #[DataProvider('knownValuesProvider')]
    public function test_get_known_values(string $varName, array $varValue): void
    {
        $this->assertSame(
            $varValue,
            Configuration::getKnownValues($varName)
        );
    }

    public static function knownValuesProvider(): array
    {
        return self::KNOWN_VALUES;
    }

    public function test_retrieve_value_library_default(): void
    {
        $value = 'simple';
        $variable = Variables::OTEL_PHP_TRACES_PROCESSOR;

        $this->assertFalse(
            Configuration::has($variable)
        );

        $this->assertSame(
            $value,
            Configuration::getEnum($variable, $value)
        );
    }

    #[DataProvider('typeProvider')]
    public function test_get_type(string $varName, string $type): void
    {
        $this->assertSame(
            $type,
            Configuration::getType($varName)
        );
    }

    public static function typeProvider(): array
    {
        return [
            'bool' => ['OTEL_EXPORTER_OTLP_INSECURE', VariableTypes::BOOL],
            'string' => ['OTEL_SERVICE_NAME', VariableTypes::STRING],
            'integer' => ['OTEL_BSP_MAX_QUEUE_SIZE', VariableTypes::INTEGER],
            'enum' => ['OTEL_LOG_LEVEL', VariableTypes::ENUM],
            'list' => ['OTEL_PROPAGATORS', VariableTypes::LIST],
            'map' => ['OTEL_RESOURCE_ATTRIBUTES', VariableTypes::MAP],
            'mixed' => ['OTEL_TRACES_SAMPLER_ARG', VariableTypes::MIXED],
        ];
    }

    #[DataProvider('defaultValueProvider')]
    public function test_get_default_value_with_empty_var(string $varName, $varValue): void
    {
        $this->setEnvironmentVariable($varName, '');

        $this->assertSame(
            $varValue,
            Configuration::getDefault($varName)
        );
    }

    #[DataProvider('defaultValueProvider')]
    public function test_get_default_value(string $varName, $varValue): void
    {
        $this->assertSame(
            $varValue,
            Configuration::getDefault($varName)
        );
    }

    public static function defaultValueProvider(): array
    {
        return self::DEFAULT_VALUES;
    }

    #[DataProvider('nonStringProvider')]
    public function test_get_non_string_value(string $method, $value): void
    {
        $_SERVER['OTEL_FOO'] = $value;
        $this->assertTrue(Configuration::has('OTEL_FOO'));
        $this->assertSame($value, call_user_func([Configuration::class, $method], 'OTEL_FOO'));
    }

    public static function nonStringProvider(): array
    {
        return [
            ['getFloat', 3.14159],
            ['getInt', 22],
            ['getBoolean', true],
            ['getRatio', 0.44],
            ['getMixed', [25, 'green']],
            ['getList', ['foo', 'bar']],
            ['getMap', ['key1' => 'val1', 'key2' => 'val2']],
        ];
    }
}
