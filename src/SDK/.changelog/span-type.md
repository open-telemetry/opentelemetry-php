### Breaking changes

- `ReadableSpanInterface` and `SpanDataInterface` have a new method, `getSpanType()`. A class that implements one of
  them, such as a test double, must add it.
- Requires `open-telemetry/api` 1.15, for `SpanBuilderInterface::setSpanType()`.

### Added

- Spans can have a span type, experimental. `SpanBuilder::setSpanType()` sets it, and `getSpanType()` on
  `ReadableSpanInterface` and `SpanDataInterface` returns it, or an empty string when the span has none. A span type
  that doesn't match the span type syntax logs an error, and the span is created without one. The console exporter
  shows the span type when it is set.
