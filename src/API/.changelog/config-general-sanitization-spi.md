### Added

- A provider for every key of `instrumentation/development.general`, registered through SPI for
  `GeneralInstrumentationConfiguration`. Those for `http` and `sanitization` create a configuration. Those for
  `code`, `db`, `gen_ai`, `messaging`, `rpc` and `stability_opt_in_list` only validate their section.
- `ComponentProvider::getConfig()` documents that the node builder it is given supports the `string` node type.
