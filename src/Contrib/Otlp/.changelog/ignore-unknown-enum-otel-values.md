### Fixed

- With the next `open-telemetry/sdk` release, an unrecognized protocol or temporality preference logs a warning and
  the default is used, instead of throwing an exception, as reported in
  [#2137](https://github.com/open-telemetry/opentelemetry-php/issues/2137). For an unrecognized signal-specific
  protocol, `OTEL_EXPORTER_OTLP_PROTOCOL` is used if set, and for an unrecognized signal-specific compression,
  `OTEL_EXPORTER_OTLP_COMPRESSION`.
