### Changed

- `WithSpanHandler` sets the stable code attributes from semantic conventions 1.46.0, and its schema URL is now
  1.46.0. `code.function.name` holds the fully qualified name, such as `My\Class::method`, and replaces
  `code.function` and `code.namespace`. `code.file.path` replaces `code.filepath`, and `code.line.number` replaces
  `code.lineno`. Update any queries or dashboards that use the old names.
