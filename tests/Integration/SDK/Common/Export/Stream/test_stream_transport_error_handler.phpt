--TEST--
Stream transports leave unrelated warnings to the application's error handler
--FILE--
<?php
require_once 'vendor/autoload.php';

use OpenTelemetry\SDK\Common\Export\Stream\StreamTransportFactory;

class SuspendingStream
{
    public $context;

    public function stream_open($path, $mode, $options, &$openedPath): bool
    {
        if ($path === 'test://missing') {
            Fiber::suspend();

            return false;
        }

        return true;
    }

    public function stream_write($data): int
    {
        if ($data === 'fatal') {
            @trigger_error('wrapper fatal', E_USER_ERROR);
        }

        Fiber::suspend();

        return strlen($data);
    }
}

stream_wrapper_register('test', SuspendingStream::class);
$factory = new StreamTransportFactory();
$transport = $factory->create('test://output', 'text/plain');
$handler = static function (int $errno, string $message): bool {
    echo $message, PHP_EOL;

    return true;
};
set_error_handler($handler);

$write = new Fiber(static fn () => $transport->send('payload')->await());
$open = new Fiber(static fn () => $factory->create('test://missing', 'text/plain'));
$write->start();
trigger_error('during write', E_USER_WARNING);
$open->start();
trigger_error('during open', E_USER_WARNING);
$write->resume();
try {
    $open->resume();
} catch (ErrorException $e) {
    echo $e->getMessage(), PHP_EOL;
}
var_dump(set_error_handler(null) === $handler);
try {
    $transport->send('fatal')->await();
} catch (ErrorException $e) {
    echo $e->getMessage(), PHP_EOL;
}
?>
--EXPECTF--
during write
during open
fopen(%S): %s
bool(true)
wrapper fatal
