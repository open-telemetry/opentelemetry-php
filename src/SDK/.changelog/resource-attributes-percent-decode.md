### Breaking changes

- `OTEL_RESOURCE_ATTRIBUTES` is percent-decoded as the spec requires. `+` stays a plus where it used to become a
  space, so `blue+green` now gives `blue+green`. Use `%20` for a space. Keys are decoded too, so `my%3Dkey` gives
  `my=key`.
