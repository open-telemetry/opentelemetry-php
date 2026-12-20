### Breaking changes

- `Logger` and `BatchLogRecordProcessor` no longer give subclasses the `protected static` log helpers from
  `LogsMessagesTrait`. `logDebug()` to `logError()` are now private instance methods, so a subclass that calls them
  gets an error, and one that redeclares them is no longer called. A subclass that logs can use `LogsMessagesTrait`
  itself.

### Added

- `LoggerProvider`, `LoggerProviderBuilder::setLogger()` and `BatchLogRecordProcessor` accept a PSR-3 logger for the
  SDK's internal messages. Loggers log through their provider's logger. Without one, messages still go to the global
  internal logger and its level.
