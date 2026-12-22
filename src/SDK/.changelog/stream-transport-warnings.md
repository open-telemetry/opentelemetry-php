### Fixed

- When a stream transport suspends during an open or write, warnings from other fibers or coroutines now reach the
  application's error handler. PHP's own stream errors are still reported as `ErrorException`.
- A warning raised inside a custom PHP stream wrapper also goes to the application's error handler, and no longer
  fails the export by itself.
