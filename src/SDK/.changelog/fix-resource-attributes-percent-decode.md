### Fixed

- `OTEL_RESOURCE_ATTRIBUTES` values are percent-decoded with `rawurldecode()`, so `+` stays a plus, as reported in
  [#2164](https://github.com/open-telemetry/opentelemetry-php/issues/2164). Anyone relying on `+` becoming a space
  will see the value change.
