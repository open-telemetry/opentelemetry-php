### Fixed

- The console log exporter no longer reports success when a write fails. `BatchLogRecordProcessor` now logs the
  error and counts those records as failed. Code that awaits `ConsoleExporter::export()` gets the transport's
  exception.
- The console log exporter ends each batch with a newline, so batches no longer run together.
