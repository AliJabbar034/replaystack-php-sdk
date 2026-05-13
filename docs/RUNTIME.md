# Runtime / Process Guards

`ReplayStack\Sdk\Runtime\ProcessGuards::install($client)` wires interpreter-level
hooks so that:

- **uncaught exceptions** are captured and re-thrown unchanged
- **fatal errors** (`E_ERROR`, `E_PARSE`, `E_CORE_ERROR`, `E_COMPILE_ERROR`,
  `E_USER_ERROR`) are captured via `register_shutdown_function`
- **PHP shutdown** triggers `flush()` so the offline queue is drained

## Usage

```php
use ReplayStack\Sdk\Runtime\ProcessGuards;

$unsubscribe = ProcessGuards::install($client, [
    uncaughtException: true,   // default
    fatalErrors:       true,   // default
    flushOnShutdown:   true,   // default
]);

// later, in tests:
$unsubscribe();
```

The returned unsubscribe callable restores `set_exception_handler` to whatever
it was before the install. Shutdown handlers cannot be removed by PHP < 8.4,
so the unsubscribe callable is a no-op for those slots; calling it is still
safe.

## FPM / SAPI behavior

When `function_exists('fastcgi_finish_request')` is true (typical PHP-FPM),
the shutdown flush calls `fastcgi_finish_request()` **first** so the response
is fully delivered to the client before we open a network connection to
ReplayStack. Result: capture has zero user-visible latency impact.

## CLI scripts / workers

`ProcessGuards::install` is just as useful in long-running CLI scripts and
queue workers: the offline queue accumulates events while you're processing,
and the shutdown hook drains it when the worker exits.

For Laravel queue workers, the service provider already installs the guards;
no extra work needed.
