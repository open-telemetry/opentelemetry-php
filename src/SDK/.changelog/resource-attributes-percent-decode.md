### Breaking changes

- `OTEL_RESOURCE_ATTRIBUTES` is percent-decoded as the spec requires. `+` stays a plus where it used to become a
  space, so `blue+green` now gives `blue+green`. Use `%20` for a space. Keys are decoded too, so `my%3Dkey` gives
  `my=key`.
- `OTEL_RESOURCE_ATTRIBUTES` is discarded with a warning when a `%` isn't followed by two hex digits, a key or value
  doesn't decode to UTF-8, or a key decodes to blank. Write `%25` for a literal `%`.

### Added

- `MapParser::parsePercentEncoded()` parses a map whose keys and values are percent-encoded.
