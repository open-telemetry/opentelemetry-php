<?php

declare(strict_types=1);

namespace OpenTelemetry\Tests\Unit\SDK\Resource\Detectors;

use OpenTelemetry\API\Behavior\Internal\Logging;
use OpenTelemetry\API\Behavior\Internal\LogWriter\LogWriterInterface;
use OpenTelemetry\SDK\Common\Configuration\Resolver\CompositeResolver;
use OpenTelemetry\SDK\Common\Configuration\Resolver\EnvironmentResolver;
use OpenTelemetry\SDK\Resource\Detectors\Environment;
use OpenTelemetry\SemConv\ResourceAttributes;
use OpenTelemetry\Tests\TestState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;
use ReflectionProperty;

#[CoversClass(Environment::class)]
class EnvironmentTest extends TestCase
{
    use TestState;

    private Environment $detector;

    #[\Override]
    public function setUp(): void
    {
        $this->detector = new Environment();
    }

    public function test_environment_default_get_resource(): void
    {
        $resource = $this->detector->getResource();

        $this->assertStringMatchesFormat('https://opentelemetry.io/schemas/%d.%d.%d', $resource->getSchemaUrl() ?? '');
        $this->assertEmpty($resource->getAttributes());
        $this->assertNull($resource->getAttributes()->get(ResourceAttributes::SERVICE_NAME));
    }

    public function test_environment_get_resource_with_resource_attributes(): void
    {
        $this->setEnvironmentVariable('OTEL_RESOURCE_ATTRIBUTES', 'key_foo=value_foo,key_bar=value_bar');

        $resource = $this->detector->getResource();

        $this->assertSame('value_foo', $resource->getAttributes()->get('key_foo'));
        $this->assertSame('value_bar', $resource->getAttributes()->get('key_bar'));
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/resource/sdk.md#specifying-resource-information-via-an-environment-variable
     */
    #[DataProvider('encodedResourceValueProvider')]
    public function test_environment_get_resource_with_encoded_value(string $value, string $expected): void
    {
        $key = 'key';
        $this->setEnvironmentVariable('OTEL_RESOURCE_ATTRIBUTES', sprintf('%s=%s', $key, $value));

        $resource = $this->detector->getResource();

        $this->assertSame($expected, $resource->getAttributes()->get($key));
    }

    public static function encodedResourceValueProvider(): array
    {
        return [
            ['%28%24foo%29', '($foo)'],
            ['%21%40%23%24%25%5E', '!@#$%^'],
            ['a+b', 'a+b'],
            ['%2B', '+'],
            ['%2C%3D', ',='],
        ];
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/resource/sdk.md#specifying-resource-information-via-an-environment-variable
     */
    public function test_environment_get_resource_with_encoded_key(): void
    {
        $this->setEnvironmentVariable('OTEL_RESOURCE_ATTRIBUTES', 'my%3Dkey%2C=value');

        $resource = $this->detector->getResource();

        $this->assertSame(['my=key,' => 'value'], $resource->getAttributes()->toArray());
    }

    public function test_environment_get_resource_from_server_array(): void
    {
        $this->setEnvironmentVariable('OTEL_RESOURCE_ATTRIBUTES', null);
        $_SERVER['OTEL_RESOURCE_ATTRIBUTES'] = ['service.name' => 'a+b%2C', 'my%3Dkey' => 'value'];

        $resource = $this->detector->getResource();

        $this->assertSame(['service.name' => 'a+b,', 'my=key' => 'value'], $resource->getAttributes()->toArray());
    }

    /**
     * Without sdk-configuration, only {@see EnvironmentResolver} reads the environment. It checks
     * `$_SERVER` in `hasVariable()` but prefers `getenv()` in `retrieveValue()`.
     */
    public function test_environment_get_resource_when_getenv_is_empty_but_server_is_not(): void
    {
        $this->configurationResolvers ??= CompositeResolver::instance()->getResolvers();
        (new ReflectionProperty(CompositeResolver::class, 'resolvers'))->setValue(CompositeResolver::instance(), [new EnvironmentResolver()]);
        $this->setEnvironmentVariable('OTEL_RESOURCE_ATTRIBUTES', 'service.name=a');
        putenv('OTEL_RESOURCE_ATTRIBUTES=');

        $resource = $this->detector->getResource();

        $this->assertEmpty($resource->getAttributes());
    }

    public function test_environment_get_resource_keeps_the_last_of_keys_that_decode_alike(): void
    {
        $this->setEnvironmentVariable('OTEL_RESOURCE_ATTRIBUTES', 'a=1,%61=2,a=3');

        $resource = $this->detector->getResource();

        $this->assertSame(['a' => '3'], $resource->getAttributes()->toArray());
    }

    public function test_environment_get_resource_with_service_name_from_resource_attributes(): void
    {
        $this->setEnvironmentVariable('OTEL_RESOURCE_ATTRIBUTES', 'service.name=test-service');

        $resource = $this->detector->getResource();

        $this->assertNotEmpty($resource->getAttributes());
        $this->assertSame('test-service', $resource->getAttributes()->get(ResourceAttributes::SERVICE_NAME));
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/resource/sdk.md#specifying-resource-information-via-an-environment-variable
     */
    #[TestWith(['foo'])]
    #[TestWith(['=x,service.name=a'])]
    #[TestWith(['service.name=a,foo'])]
    #[TestWith(['service.name=a,%FF=x'])]
    #[TestWith(['service.name=%E2%82'])]
    #[TestWith(['service.name=50%'])]
    #[TestWith(['service.name=a,%20=x'])]
    #[TestWith(['service.name=50%,service.name=a'])]
    public function test_malformed_resource_attributes_are_discarded_with_a_warning(string $value): void
    {
        $this->setEnvironmentVariable('OTEL_RESOURCE_ATTRIBUTES', $value);
        $logWriter = $this->createMock(LogWriterInterface::class);
        $logWriter->expects($this->once())->method('write')
            ->with(LogLevel::WARNING, $this->stringContains('OTEL_RESOURCE_ATTRIBUTES'), $this->anything());
        Logging::setLogWriter($logWriter);

        $resource = $this->detector->getResource();

        $this->assertEmpty($resource->getAttributes());
    }
}
