### Changed

- `Logs\Exporter\ConsoleExporter` and `Trace\SpanExporter\ConsoleSpanExporter` write to `php://stdout` when no
  transport is given, as `ConsoleMetricExporter` already does. Passing a transport works as before.
