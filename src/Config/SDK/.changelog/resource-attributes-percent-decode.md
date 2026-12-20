### Breaking changes

- Requires `open-telemetry/sdk` 1.22, for its percent-decoding of resource attributes.
- `resource.attributes_list` keys and values are percent-decoded, matching `OTEL_RESOURCE_ATTRIBUTES`. They used to
  be kept as written, so `path=%2F` now gives `/`. Write `%25` for a literal `%`.
- A `resource.attributes_list` that doesn't decode is rejected when the configuration loads: a `%` not followed by
  two hex digits, a key or value that isn't UTF-8 once decoded, or a key that decodes to blank.

### Added

- `Validation::ensurePercentEncodedKeyValueList()`.
