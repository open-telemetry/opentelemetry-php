--TEST--
ConsoleExporter writes to stdout when no transport is given
--FILE--
<?php
require_once 'vendor/autoload.php';

use OpenTelemetry\API\Logs\LogRecord;
use OpenTelemetry\SDK\Logs\Exporter\ConsoleExporter;
use OpenTelemetry\SDK\Logs\LoggerProvider;
use OpenTelemetry\SDK\Logs\Processor\SimpleLogRecordProcessor;

$loggerProvider = LoggerProvider::builder()
    ->addLogRecordProcessor(new SimpleLogRecordProcessor(new ConsoleExporter()))
    ->build();

$loggerProvider->getLogger('test')->emit(new LogRecord('hello'));
$loggerProvider->shutdown();
?>
--EXPECTF--
%A"body": "hello",%A
