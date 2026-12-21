### Breaking changes

- Requires `open-telemetry/sdk` 1.22, for its percent-decoding of header lists.
- `OTEL_EXPORTER_OTLP_HEADERS`, the per-signal header variables and `headers_list` are rejected when a value has a
  `%` not followed by two hex digits, or doesn't decode to UTF-8. A literal `%` used to be sent as written. Write
  `%25` instead. Header names are still not decoded. A bad `headers_list` fails the configuration when it loads.
