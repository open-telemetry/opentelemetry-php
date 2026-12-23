### Breaking changes

- Requires `open-telemetry/sdk` 1.22, for its percent-decoding of resource attributes.
- `resource.attributes_list` keys and values are percent-decoded, matching `OTEL_RESOURCE_ATTRIBUTES`. They used to
  be kept as written, so `path=%2F` now gives `/`. Write `%25` for a literal `%`.
- A `resource.attributes_list` that doesn't decode now fails the whole configuration, so no SDK is built. That covers
  a `%` not followed by two hex digits, a key or value that isn't UTF-8 once decoded, and a key that decodes to blank.
  `OTEL_RESOURCE_ATTRIBUTES` without a configuration file only loses its attributes, so check any
  `attributes_list: ${OTEL_RESOURCE_ATTRIBUTES}` before upgrading.

### Added

- `Validation::ensurePercentEncodedKeyValueList()`.
