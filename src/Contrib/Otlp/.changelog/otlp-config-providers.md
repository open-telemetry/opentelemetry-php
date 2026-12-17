### Breaking changes

- Conflicts with `open-telemetry/sdk-configuration` below 0.13, which registers the same OTLP exporter providers.
  Upgrade it with this package.

### Added

- The `otlp_http`, `otlp_grpc` and `otlp_file/development` span, metric and log record exporter providers for
  declarative configuration, registered through SPI. They used to ship in `open-telemetry/sdk-configuration`.
