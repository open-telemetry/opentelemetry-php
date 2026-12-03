<?php

declare(strict_types=1);

namespace OpenTelemetry\Example;

require __DIR__ . '/../../vendor/autoload.php';

use OpenTelemetry\API\Baggage\Baggage;
use OpenTelemetry\API\Baggage\Propagation\BaggagePropagator;
use OpenTelemetry\Context\Propagation\EnvironmentGetterSetter;

$propagator = BaggagePropagator::getInstance();
$envGetterSetter = EnvironmentGetterSetter::getInstance();

$isChild = isset($argv[1]) && $argv[1] === 'child';

if (!$isChild) {
    // Copy the environment once, before injecting, without any inherited propagation variables
    $baseEnv = getenv();
    foreach ($propagator->fields() as $field) {
        unset($baseEnv[preg_replace('/[^A-Z0-9_]/', '_', strtoupper($field))]);
    }

    $baggage = Baggage::getBuilder()
        ->set('key1', 'value1')
        ->set('key2', 'value2')
        ->build();
    $baggageScope = $baggage->activate();

    // Inject baggage into a copy of that environment, one for each child process
    $env = $baseEnv;
    $propagator->inject($env, $envGetterSetter);

    // Execute child process with that environment
    $process = proc_open([PHP_BINARY, __FILE__, 'child'], [STDIN, STDOUT, STDERR], $pipes, null, $env);
    if ($process === false) {
        echo 'Failed to execute child process.' . PHP_EOL;
    } else {
        proc_close($process);
    }

    $baggageScope->detach();
} else {
    // Extract baggage from environment variables
    $context = $propagator->extract(getenv(), $envGetterSetter);
    $scope = $context->activate();

    // Get values from baggage
    $baggage = Baggage::getCurrent();
    echo 'key1: ' . $baggage->getValue('key1') . PHP_EOL;
    echo 'key2: ' . $baggage->getValue('key2') . PHP_EOL;

    $scope->detach();
}
