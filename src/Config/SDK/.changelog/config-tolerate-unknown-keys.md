### Changed

- A file whose `file_format` is a newer minor, such as `"1.2"`, parses when it sets properties that minor added.
  Unknown properties are dropped, and the newer-minor warning names each one. A misspelt property in such a file
  only warns. A `1.0` file is still checked strictly, and an unknown component still fails to parse.

### Fixed

- An error below a list item names the item's index, as in `meter_provider.views.0.stream`. The index was missing,
  as in `meter_provider.views..stream`.
