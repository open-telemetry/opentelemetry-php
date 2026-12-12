--TEST--
An unknown enum value or an invalid ratio in one source is ignored, and the next source that sets the variable is used.
--DESCRIPTION--
https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/configuration/sdk-environment-variables.md#enum
https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/configuration/common.md#numeric
--INI--
OTEL_FOO_MODE=Fast
OTEL_TRACES_SAMPLER_ARG=0.25
--ENV--
OTEL_PHP_LOG_DESTINATION=stdout
OTEL_FOO_MODE=bogus
OTEL_TRACES_SAMPLER_ARG=2
--FILE--
<?php

require_once 'vendor/autoload.php';

use OpenTelemetry\SDK\Common\Configuration\Configuration;
use OpenTelemetry\SDK\Common\Configuration\EnvResolver;
use OpenTelemetry\SDK\Common\Configuration\Variables;

echo (new EnvResolver())->enum('OTEL_FOO_MODE', ['fast', 'slow']), "\n";
echo Configuration::getRatio(Variables::OTEL_TRACES_SAMPLER_ARG), "\n";

?>
--EXPECTF--
OpenTelemetry: [warning] Unknown value "bogus" for OTEL_FOO_MODE, ignoring it in %s(%d)fast
OpenTelemetry: [warning] Invalid ratio value "2" for OTEL_TRACES_SAMPLER_ARG, ignoring it in %s(%d)0.25
