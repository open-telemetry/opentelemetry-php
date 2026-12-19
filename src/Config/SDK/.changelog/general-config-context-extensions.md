### Added

- A `php` instrumentation's component provider finds the `general` configurations, such as
  `General\HttpConfig` and `General\SanitizationConfig`, as extensions of its `Context`.

### Changed

- When a `php` instrumentation's configuration has the same class as a `general` one,
  `getInstrumentationConfig()->get()` now returns the `php` one, where it used to return the
  `general` one. Configuration from environment variables already worked this way.
