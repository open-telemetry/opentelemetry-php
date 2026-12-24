### Fixed

- When a stream transport suspends during an open or write, warnings, notices and deprecations from other fibers or
  coroutines now reach the application's error handler. PHP's own stream errors, along with `E_USER_ERROR` and
  `E_RECOVERABLE_ERROR` from any code, are still converted to `ErrorException`. While the transport is opening or
  writing, that handler can be called for error levels it wasn't registered for, because PHP doesn't expose those
  levels; a handler that throws should check the level first.
- A warning, notice or deprecation raised inside a custom PHP stream wrapper also goes to the application's error
  handler, and no longer fails the export by itself.
