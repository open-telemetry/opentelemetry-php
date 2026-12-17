--TEST--
ConsoleSpanExporter writes to stdout when no transport is given
--FILE--
<?php
require_once 'vendor/autoload.php';

use OpenTelemetry\SDK\Trace\SpanExporter\ConsoleSpanExporter;
use OpenTelemetry\SDK\Trace\SpanProcessor\SimpleSpanProcessor;
use OpenTelemetry\SDK\Trace\TracerProviderBuilder;

$tracerProvider = (new TracerProviderBuilder())
    ->addSpanProcessor(new SimpleSpanProcessor(new ConsoleSpanExporter()))
    ->build();

$tracerProvider->getTracer('test')->spanBuilder('hello')->startSpan()->end();
$tracerProvider->shutdown();
?>
--EXPECTF--
%A"name": "hello",%A
