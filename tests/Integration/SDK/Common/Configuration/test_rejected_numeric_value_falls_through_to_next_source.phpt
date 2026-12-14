--TEST--
A numeric value rejected in one source is ignored, and the next source that sets the variable is used.
--DESCRIPTION--
https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/configuration/common.md#numeric
--INI--
OTEL_BSP_SCHEDULE_DELAY=500
OTEL_BLRP_SCHEDULE_DELAY=750
--ENV--
OTEL_PHP_LOG_DESTINATION=stdout
OTEL_BSP_SCHEDULE_DELAY=-1
OTEL_BLRP_SCHEDULE_DELAY=abc
OTEL_BSP_EXPORT_TIMEOUT=-1
--FILE--
<?php

require_once 'vendor/autoload.php';

use OpenTelemetry\SDK\Common\Configuration\Configuration;
use OpenTelemetry\SDK\Common\Configuration\Variables;

echo Configuration::getInt(Variables::OTEL_BSP_SCHEDULE_DELAY), "\n";
echo Configuration::getInt(Variables::OTEL_BLRP_SCHEDULE_DELAY), "\n";
echo Configuration::getInt(Variables::OTEL_BSP_EXPORT_TIMEOUT), "\n";

?>
--EXPECTF--
OpenTelemetry: [warning] Out of range value "-1" for OTEL_BSP_SCHEDULE_DELAY, ignoring it in %s(%d)500
OpenTelemetry: [warning] Invalid integer value "abc" for OTEL_BLRP_SCHEDULE_DELAY, ignoring it in %s(%d)750
OpenTelemetry: [warning] Out of range value "-1" for OTEL_BSP_EXPORT_TIMEOUT, ignoring it in %s(%d)30000
