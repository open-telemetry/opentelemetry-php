### Fixed

- `resource.attributes_list` values are percent-decoded with `rawurldecode()`, so `+` stays a plus, as reported in
  [#2164](https://github.com/open-telemetry/opentelemetry-php/issues/2164).
