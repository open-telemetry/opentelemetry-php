### Breaking changes

- Requires `open-telemetry/sdk` 1.22, for its percent-decoding of resource attributes.
- `resource.attributes_list` keys and values are percent-decoded, matching `OTEL_RESOURCE_ATTRIBUTES`. They used to
  be kept as written, so `path=%2F` now gives `/`. Write `%25` for a literal `%`.
