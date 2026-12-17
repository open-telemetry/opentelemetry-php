### Breaking changes

- `ConsoleExporterFactory` (logs) and `ConsoleSpanExporterFactory` create their exporter without a transport, as
  `ConsoleMetricExporterFactory` already does, so it writes to `php://stdout` by default. A custom `stream` transport
  factory registered in the `Registry` no longer applies to them; to use a different transport, construct the
  exporter with it directly.
