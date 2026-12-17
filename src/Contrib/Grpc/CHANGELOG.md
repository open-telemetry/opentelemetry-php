# Changelog

Notable changes to `open-telemetry/transport-grpc`. Loosely follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), with a Breaking changes section first so
upgraders can check them in one place.

## Unreleased

## 1.4.1 - 2026-12-17

### Fixed

- The process could abort at exit with `Check failed: wakeup_fd_->Wakeup().ok()`. ext-grpc kept the transport's
  channel in a cache until module shutdown, and destroying it there races gRPC's own threads. Each transport now has
  its own channel, closed by `shutdown()`. Under php-fpm, each request opens a new connection to the collector
  instead of reusing the worker's ([#2196]).

## 1.4.0 - 2026-11-19

### Breaking changes

- Requires `open-telemetry/sdk` 1.17 and `tbachert/spi`. The `grpc` transport factory is registered through SPI. Allow
  the `tbachert/spi` Composer plugin for the early registration, without it the factory is registered when the
  package's autoload file loads, as before ([#2120]).

## 1.3.0 - 2026-11-06

### Breaking changes

- Requires PHP 8.2 ([#2091]).

### Fixed

- A timeout of `0` set a deadline that had already passed, so every export failed. It means no
  deadline ([#2095]).

## 1.2.0 and earlier

See the [GitHub releases](https://github.com/opentelemetry-php/transport-grpc/releases).

[#2091]: https://github.com/open-telemetry/opentelemetry-php/pull/2091
[#2095]: https://github.com/open-telemetry/opentelemetry-php/pull/2095
[#2120]: https://github.com/open-telemetry/opentelemetry-php/pull/2120
[#2196]: https://github.com/open-telemetry/opentelemetry-php/pull/2196
