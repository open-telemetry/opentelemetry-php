### Breaking changes

- `SpanBuilderInterface` has a new method, `setSpanType()`. A class that implements the interface must add it.
  Conflicts with `open-telemetry/sdk` below 1.22, whose span builder doesn't have it.

### Added

- `SpanBuilderInterface::setSpanType()`, experimental, sets the span type: the class of spans that a span belongs to,
  such as HTTP client requests. The noop span builder ignores it.
