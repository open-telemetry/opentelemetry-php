### Added

- `OpenTelemetry\SDK\Common\Export\PartialSuccessInterface`: an exporter can implement it to report how many items
  the receiver rejected in a partial success, so the batch processors count only those as failed.

### Fixed

- `BatchSpanProcessor` and `BatchLogRecordProcessor` internal metrics follow the semantic conventions. If you collect
  them, counts and attributes change: a drop because the queue is full has `error.type` `queue_full` instead of
  `_OTHER`; `processed` counts a batch when it is passed to the exporter, without `error.type` even if the export
  fails; and `exported` has `error.type` `_OTHER` when the export returns `false`, which counted as a success.
  When the exporter implements the new `PartialSuccessInterface` and reports a partial success, only the rejected
  items have `error.type` `rejected`.
