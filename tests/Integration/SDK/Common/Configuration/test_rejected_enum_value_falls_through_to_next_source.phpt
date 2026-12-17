--TEST--
An enum value rejected in one source is ignored, and the next source that sets the variable is used.
--DESCRIPTION--
https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/configuration/sdk-environment-variables.md#enum
--INI--
OTEL_TRACES_SAMPLER=always_off
OTEL_EXPORTER_OTLP_COMPRESSION=also-bogus
--ENV--
OTEL_PHP_LOG_DESTINATION=stdout
OTEL_TRACES_SAMPLER=bogus
OTEL_EXPORTER_OTLP_COMPRESSION=bogus
--FILE--
<?php

require_once 'vendor/autoload.php';

use OpenTelemetry\SDK\Common\Configuration\Configuration;
use OpenTelemetry\SDK\Common\Configuration\EnvResolver;
use OpenTelemetry\SDK\Common\Configuration\Variables;

echo Configuration::getEnum(Variables::OTEL_TRACES_SAMPLER), "\n";
echo Configuration::getEnum(Variables::OTEL_EXPORTER_OTLP_COMPRESSION, 'none'), "\n";

$resolver = new EnvResolver();
var_dump($resolver->enum(Variables::OTEL_TRACES_SAMPLER, ['always_off']));
var_dump($resolver->enum(Variables::OTEL_EXPORTER_OTLP_COMPRESSION, ['gzip', 'none']));

?>
--EXPECTF--
OpenTelemetry: [warning] Unknown value "bogus" for OTEL_TRACES_SAMPLER, ignoring it in %s(%d)always_off
OpenTelemetry: [warning] Unknown value "bogus" for OTEL_EXPORTER_OTLP_COMPRESSION, ignoring it in %s(%d)OpenTelemetry: [warning] Unknown value "also-bogus" for OTEL_EXPORTER_OTLP_COMPRESSION, using default "none" in %s(%d)none
string(10) "always_off"
NULL
