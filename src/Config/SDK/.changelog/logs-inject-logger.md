### Breaking changes

- Requires `open-telemetry/sdk` 1.21, for the logger provider's and the `batch` log record processor's loggers.

### Changed

- The logger provider's and the `batch` log record processor's internal messages honour the configured `log_level`.
  They used to follow the global log level.
