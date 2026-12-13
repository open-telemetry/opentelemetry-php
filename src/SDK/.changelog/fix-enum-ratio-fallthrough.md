### Fixed

- `EnvResolver::enum()` logs a warning for an unknown value, and tries the next source that sets the variable.
  `Configuration::getRatio()` ignores an invalid ratio with a warning and tries the next source, then the default. It
  threw on the first invalid value, even when php.ini set a valid one.
