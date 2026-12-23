### Fixed

- The console metric exporter now groups metrics by instrumentation scope. Its JSON output uses a `scopes` list
  instead of putting every metric under the first meter's `scope`.
