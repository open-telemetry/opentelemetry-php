### Breaking changes

- Requires `open-telemetry/sdk` 1.22, for its percent-decoding of header lists.

### Fixed

- Bytes that aren't UTF-8 after percent-decoding a header value become U+FFFD, as W3C Baggage requires. This applies
  to `OTEL_EXPORTER_OTLP_HEADERS`, the per-signal header variables and `headers_list`.
