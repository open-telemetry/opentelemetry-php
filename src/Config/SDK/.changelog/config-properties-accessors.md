### Breaking changes

- Requires `open-telemetry/api` 1.15, for the new `ConfigProperties` accessors.

### Added

- `Configuration::getInstrumentationConfig()` gives access to the `php` and `general` nodes of
  `instrumentation/development` as written, through the new `ConfigProperties` accessors. An instrumentation no longer
  needs a component provider to read its configuration.

### Changed

- `Configuration::getInstrumentationConfig()` no longer throws when a component provider rejects its configuration. It
  logs a warning, `get()` returns null for every class, and the accessors still work.
- An invalid environment variable substitution in a `php` or `general` property that no component provider reads logs a
  warning, and the accessors find no properties. It used to be ignored.
- A list or `true` in place of a mapping, in `instrumentation/development`, `php` or `general`, is invalid configuration
  and logs a warning. It used to be ignored silently.
- A `php` entry with no component provider is logged at debug, not warning.
