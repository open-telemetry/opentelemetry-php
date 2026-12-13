### Fixed

- An unrecognized enum `OTEL_*` value, such as `OTEL_TRACES_SAMPLER=not-a-sampler`, logs a warning and the default
  is used, as reported in [#2137](https://github.com/open-telemetry/opentelemetry-php/issues/2137). It used to abort
  SDK initialization for the sampler and span processor, and an unknown `OTEL_METRICS_EXEMPLAR_FILTER` now means
  `trace_based` instead of no exemplars. `OTEL_TRACES_SAMPLER=xray`, which the SDK can't build, also falls back to
  `parentbased_always_on`.
