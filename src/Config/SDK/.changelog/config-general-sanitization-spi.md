### Added

- `instrumentation/development.general` loads the providers registered through SPI for
  `GeneralInstrumentationConfiguration`, so a package can provide a general section.

### Changed

- A key of `instrumentation/development.general` that no provider is registered for is skipped with a warning. It
  used to be ignored silently. `open-telemetry/api` registers a provider for every key of the schema.
- A null item in `request_captured_headers`, `response_captured_headers`, `known_methods` or
  `sensitive_query_parameters` is a configuration error. It used to be accepted.
