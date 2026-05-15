# ReplayStack PHP SDK

> Backend event capture, exception tracing, and replay debugging for PHP — feature parity with the [TypeScript](../replaystack-sdk) and [Python](../replaystack-python-sdk) SDKs.

**Packagist:** [`replaystack/sdk`](https://packagist.org/packages/replaystack/sdk)

Drop-in support for **Laravel**, **Symfony**, **Slim**, and **plain PHP**. Built on PSR-7 / PSR-15 so it also slots into Mezzio, Yii 3, Tempest, Roadrunner, FrankenPHP — anything PSR-15 friendly.

[![PHP Version](https://img.shields.io/badge/php-%3E%3D8.1-blue.svg)](https://www.php.net/) [![Tests](https://img.shields.io/badge/tests-44%20passing-brightgreen.svg)](#testing)

## Highlights

- One-line setup for Laravel, Symfony, Slim
- Per-request breadcrumb scope (no cross-talk between concurrent FPM workers / Swoole / RR coroutines)
- Sensitive-data masking with case-insensitive field matching and circular-reference safety
- Probabilistic sampling + ignore-paths with glob support (`/internal/*`)
- Offline queue with retry + queue-drop hook
- `flush()` / `close()` lifecycle, plus auto-flush on PHP shutdown
- Process guards: uncaught exceptions, fatal errors, FPM graceful shutdown
- Auth-mode auto-detection (`bearer`, `basic`, `api_key`, `cookie`, `other`, `none`)
- camelCase wire format identical to TS/Python SDKs — same backend, no surprises

## Installation

```bash
composer require replaystack/sdk
```

Requirements:

- PHP **8.1+**
- ext-curl
- ext-json

## Quick start (any framework, any runtime)

```php
use ReplayStack\Sdk\Config;
use ReplayStack\Sdk\ReplayStack;
use ReplayStack\Sdk\Runtime\ProcessGuards;

$client = new ReplayStack(new Config(
    apiKey: getenv('REPLAYSTACK_API_KEY'),
    serviceName: 'orders-api',
    environment: 'production',
    sampleRate: 1.0,
    maskFields: ['phoneNumber', 'ssn'],
    ignoredPaths: ['/health', '/internal/*'],
));

// Capture uncaught exceptions, fatal errors, and flush on shutdown.
ProcessGuards::install($client);

$client->addBreadcrumb('checkout started', 'http', 'info', ['orderId' => 42]);

try {
    // ...your code...
} catch (\Throwable $e) {
    $client->captureException($e, ['endpoint' => '/checkout', 'statusCode' => 500]);
    throw $e;
}
```

## Laravel

The package auto-registers a service provider and facade.

```bash
composer require replaystack/sdk
php artisan vendor:publish --tag=replaystack-config
```

`.env`:

```dotenv
REPLAYSTACK_API_KEY=rs_live_xxxxxxxxxxxxxxxx
REPLAYSTACK_ENVIRONMENT=${APP_ENV}
REPLAYSTACK_SAMPLE_RATE=1.0
```

Use the facade anywhere:

```php
use ReplayStack\Sdk\Integrations\Laravel\Facades\ReplayStack;

ReplayStack::addBreadcrumb('querying products', 'db');
ReplayStack::captureException($e, ['endpoint' => '/products']);
```

See [`docs/LARAVEL.md`](docs/LARAVEL.md).

## Symfony

```bash
composer require replaystack/sdk
```

`config/bundles.php`:

```php
return [
    ReplayStack\Sdk\Integrations\Symfony\ReplayStackBundle::class => ['all' => true],
];
```

`config/packages/replaystack.yaml`:

```yaml
replaystack:
    api_key: '%env(REPLAYSTACK_API_KEY)%'
    environment: '%env(APP_ENV)%'
    sample_rate: 1.0
```

The bundle wires a `kernel.event_subscriber` that captures every non-ignored
request, attaches breadcrumbs, and propagates `x-trace-id` automatically.

See [`docs/SYMFONY.md`](docs/SYMFONY.md).

## Slim / PSR-15

```php
use ReplayStack\Sdk\Integrations\Slim\ReplayStackMiddleware;
use ReplayStack\Sdk\Integrations\Psr15\MiddlewareOptions;

$app->add(new ReplayStackMiddleware($client, new MiddlewareOptions(
    ignoredPaths: ['/health', '/internal/*'],
)));
```

For raw PSR-15 (Mezzio, etc.), import
`ReplayStack\Sdk\Integrations\Psr15\ReplayStackMiddleware` directly.

See [`docs/SLIM.md`](docs/SLIM.md).

## Configuration

Every option can be set via env var or constructor argument; the constructor
wins.

| Env var | Config field | Default |
|---|---|---|
| `REPLAYSTACK_API_KEY` | `apiKey` | _required_ |
| `REPLAYSTACK_ENDPOINT` | `endpoint` | `https://api.replaystack.co` |
| `REPLAYSTACK_INGEST_URL` | `ingestUrl` | `{endpoint}/api/v1/ingest/events` |
| `REPLAYSTACK_SERVICE_NAME` | `serviceName` | – |
| `REPLAYSTACK_ENVIRONMENT` | `environment` | `APP_ENV` or `development` |
| `REPLAYSTACK_APP_VERSION` | `appVersion` | `APP_VERSION` |
| `REPLAYSTACK_COMMIT_HASH` | `commitHash` | `COMMIT_HASH` |
| `REPLAYSTACK_ENABLED` | `enabled` | `true` |
| `REPLAYSTACK_TIMEOUT_MS` | `timeoutSeconds` | `2.5s` |
| `REPLAYSTACK_RETRIES` | `maxRetries` | `1` |
| `REPLAYSTACK_SAMPLE_RATE` | `sampleRate` | `1.0` |
| `REPLAYSTACK_CAPTURE_SUCCESS` | `captureSuccess` | `true` |
| `REPLAYSTACK_MAX_PAYLOAD_SIZE_BYTES` | `maxPayloadBytes` | `524288` |
| `REPLAYSTACK_MAX_BREADCRUMBS` | `maxBreadcrumbs` | `50` |
| `REPLAYSTACK_OFFLINE_QUEUE_MAX` | `offlineQueueMax` | `100` |
| `REPLAYSTACK_FLUSH_INTERVAL_MS` | `flushIntervalSeconds` | `0` (off) |

## Data masking

By default the following fields are scrubbed wherever they appear in headers
or request/response payloads:

```
authorization, password, passwd, pwd, token, access_token, refresh_token,
apikey, api_key, secret, client_secret, cookie, set-cookie, cardnumber,
card_number, cvv, otp
```

Matching is case-insensitive and treats `-` / `_` / space as equivalent. Add
your own with `maskFields: ['phone_number', 'national_id']`.

## Lifecycle

```php
$client->flush();          // synchronously drain the offline queue
$client->flush(2.0);       // with a deadline
$client->close();          // stop accepting + drain
```

`ProcessGuards::install($client)` additionally:

- forwards uncaught exceptions to `captureException()` and re-throws
- captures fatal errors (`E_ERROR`, `E_PARSE`, `E_USER_ERROR`, ...) via `register_shutdown_function`
- calls `fastcgi_finish_request()` before flushing under FPM so user-visible latency is unchanged

## Testing

```bash
composer install
vendor/bin/phpunit
```

44 tests / 200+ assertions covering utils, masking, auth detection,
stacktrace parsing, client lifecycle, offline queue, and the PSR-15 middleware.

## License

MIT — see [LICENSE](LICENSE).
