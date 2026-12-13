### Added

- `SpanExporter` and `LogsExporter` implement `PartialSuccessInterface`, so the batch processors count only the
  spans or log records the collector rejected as failed.
