<?php

declare(strict_types=1);

require 'vendor/autoload.php';

use OpenTelemetry\API\Trace\Propagation\TraceContextPropagator;
use OpenTelemetry\Context\Propagation\EnvironmentGetterSetter;
use OpenTelemetry\SDK\Trace\SpanExporter\ConsoleSpanExporterFactory;
use OpenTelemetry\SDK\Trace\SpanProcessor\SimpleSpanProcessor;
use OpenTelemetry\SDK\Trace\TracerProvider;

$tracerProvider = new TracerProvider(
    new SimpleSpanProcessor(
        (new ConsoleSpanExporterFactory())->create()
    )
);
$tracer = $tracerProvider->getTracer('io.opentelemetry.contrib.php');

$propagator = TraceContextPropagator::getInstance();
$envGetterSetter = EnvironmentGetterSetter::getInstance();

$isChild = isset($argv[1]) && $argv[1] === 'child';

if (!$isChild) {
    // Copy the environment once, before injecting, without any inherited propagation variables
    $baseEnv = getenv();
    foreach ($propagator->fields() as $field) {
        unset($baseEnv[preg_replace('/[^A-Z0-9_]/', '_', strtoupper($field))]);
    }

    $span = $tracer->spanBuilder('root')->startSpan();
    $scope = $span->activate();

    // Inject trace context into a copy of that environment, one for each child process
    $env = $baseEnv;
    $propagator->inject($env, $envGetterSetter);

    // Execute child process with that environment
    $process = proc_open([PHP_BINARY, __FILE__, 'child'], [STDIN, STDOUT, STDERR], $pipes, null, $env);
    if ($process === false) {
        echo 'Failed to execute child process.' . PHP_EOL;
    } else {
        proc_close($process);
    }

    $scope->detach();
    $span->end();
} else {
    // Extract trace context from environment variables
    $context = $propagator->extract(getenv(), $envGetterSetter);
    $scope = $context->activate();

    // Start child span with parent context
    $span = $tracer->spanBuilder('child-span')->setParent($context)->startSpan();
    $spanContext = $span->getContext();

    $scope->detach();
    $span->end();
}

$tracerProvider->shutdown();
