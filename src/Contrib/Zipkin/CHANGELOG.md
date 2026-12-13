# Changelog

Notable changes to `open-telemetry/exporter-zipkin`. Loosely follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), with a Breaking changes section first so
upgraders can check them in one place.

## Unreleased

## 1.6.0 - 2026-12-04

### Breaking changes

- Requires `open-telemetry/sdk` 1.18 and `open-telemetry/api` 1.11, for the exporter's logger ([#2160]).
- `Exporter` no longer gives subclasses the `protected static` log helpers from `LogsMessagesTrait`. `logDebug()` to
  `logError()` are now private instance methods, so a subclass that calls them gets an error, and one that redeclares
  them is no longer called. A subclass that logs can use `LogsMessagesTrait` itself ([#2160]).

### Added

- `Exporter` accepts a PSR-3 logger for its internal messages. Without one, messages still go to the global
  internal logger and its level ([#2160]).

## 1.5.0 - 2026-11-19

### Breaking changes

- Requires `open-telemetry/sdk` 1.17 and `tbachert/spi`. The `zipkin` exporter factory is registered through SPI. Allow
  the `tbachert/spi` Composer plugin for the early registration, without it the factory is registered when the
  package's autoload file loads, as before ([#2120]).

## 1.4.0 - 2026-11-06

### Breaking changes

- Requires PHP 8.2 ([#2091]).

### Deprecated

- This package, as the spec deprecates the Zipkin exporter. Zipkin accepts OTLP, so use
  `open-telemetry/exporter-otlp`. Creating the exporter from `OTEL_TRACES_EXPORTER=zipkin` triggers
  `E_USER_DEPRECATED` ([#2092]).

## 1.3.0 and earlier

See the [GitHub releases](https://github.com/opentelemetry-php/exporter-zipkin/releases).

[#2091]: https://github.com/open-telemetry/opentelemetry-php/pull/2091
[#2092]: https://github.com/open-telemetry/opentelemetry-php/pull/2092
[#2120]: https://github.com/open-telemetry/opentelemetry-php/pull/2120
[#2160]: https://github.com/open-telemetry/opentelemetry-php/pull/2160
