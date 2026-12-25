### Breaking changes

- `ConfigProperties` has new methods, listed under Added. A class that implements the interface must add them. The
  interface is experimental.

### Added

- `ConfigProperties` has the accessors from the specification: `has()`, `getPropertyKeys()`, `getString()`, `getBool()`,
  `getInt()`, `getFloat()`, `getMapping()`, and list forms such as `getStringList()` and `getMappingList()`. An
  instrumentation can read its own `instrumentation/development` node without a component provider. This needs a
  version of `open-telemetry/sdk-configuration` that requires `open-telemetry/api` 1.15. With an older one, the
  accessors find no properties.
- `ArrayConfigProperties`, a `ConfigProperties` over an array. It is experimental.
