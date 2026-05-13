# Laravel integration

The ReplayStack PHP SDK ships first-class Laravel support: a service provider,
a global middleware, a facade, and Laravel package discovery.

## Install

```bash
composer require replaystack/sdk
php artisan vendor:publish --tag=replaystack-config
```

That publishes `config/replaystack.php`. The service provider and
`ReplayStack` facade are registered automatically via Laravel package
discovery (`composer.json#extra.laravel`).

## Configure

`.env`:

```dotenv
REPLAYSTACK_API_KEY=rs_live_xxxxxxxxxxxxxxxx
REPLAYSTACK_ENVIRONMENT=${APP_ENV}
REPLAYSTACK_SAMPLE_RATE=1.0
REPLAYSTACK_MIDDLEWARE_ENABLED=true
REPLAYSTACK_PROCESS_GUARDS=true
```

`config/replaystack.php`:

```php
return [
    'api_key'           => env('REPLAYSTACK_API_KEY'),
    'endpoint'          => env('REPLAYSTACK_ENDPOINT', 'https://api.replaystack.co'),
    'environment'       => env('REPLAYSTACK_ENVIRONMENT', env('APP_ENV', 'production')),
    'service_name'      => env('REPLAYSTACK_SERVICE_NAME', env('APP_NAME')),
    'sample_rate'       => (float) env('REPLAYSTACK_SAMPLE_RATE', 1.0),
    'mask_fields'       => ['phone_number', 'ssn'],
    'ignored_paths'     => ['/horizon*', '/telescope*'],
    'middleware'        => [
        'enabled'        => (bool) env('REPLAYSTACK_MIDDLEWARE_ENABLED', true),
        'ignored_paths'  => ['/health', '/metrics', '/favicon.ico'],
    ],
    'process_guards'    => (bool) env('REPLAYSTACK_PROCESS_GUARDS', true),
];
```

## What is registered

| Binding | Purpose |
|---|---|
| `ReplayStack\Sdk\ReplayStack` (singleton) | Inject `ReplayStack $client` into any constructor |
| Alias `replaystack` | Resolve via `app('replaystack')` |
| Facade `ReplayStack` | `ReplayStack::captureException($e)` |
| Global middleware `ReplayStackMiddleware` | Captures every request, masks sensitive data, propagates `x-trace-id` |
| Process guards | Catches uncaught exceptions and fatal errors |

The middleware is prepended at boot, so it runs even when route-level
middleware short-circuits.

## Usage

```php
use ReplayStack\Sdk\Integrations\Laravel\Facades\ReplayStack;
use ReplayStack\Sdk\Enums\LogLevel;

class OrderController extends Controller
{
    public function store(Request $request)
    {
        ReplayStack::addBreadcrumb('order.create.start', 'http', LogLevel::Info, ['userId' => $request->user()->id]);

        try {
            $order = Order::create($request->validated());
            return response()->json($order);
        } catch (\Throwable $e) {
            ReplayStack::captureException($e, [
                'endpoint' => '/orders',
                'statusCode' => 500,
            ]);
            throw $e;
        }
    }
}
```

## Trace ID propagation

The middleware:

1. Reads `x-trace-id` from the incoming request (or generates a UUID v4).
2. Writes it back to the response as `x-trace-id`.
3. Tags every captured event with it.

To propagate the trace ID into downstream service calls, read it back from the
response headers — or copy it into the request attributes for your own code.

## Disabling the middleware

Set `REPLAYSTACK_MIDDLEWARE_ENABLED=false`. You can still capture events
manually via the facade or by injecting the `ReplayStack` client.

## Disabling process guards

Set `REPLAYSTACK_PROCESS_GUARDS=false`. You can install them yourself later via
`ProcessGuards::install($app->make(ReplayStack::class))`.
