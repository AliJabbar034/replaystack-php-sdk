# Slim / PSR-15 integration

The Slim integration is a thin shim around the framework-agnostic PSR-15
middleware (`ReplayStack\Sdk\Integrations\Psr15\ReplayStackMiddleware`). Use
the Slim class for a friendlier import path; the underlying behavior is
identical.

## Slim 4

```bash
composer require replaystack/sdk slim/slim
```

```php
use ReplayStack\Sdk\Config;
use ReplayStack\Sdk\Integrations\Psr15\MiddlewareOptions;
use ReplayStack\Sdk\Integrations\Slim\ReplayStackMiddleware;
use ReplayStack\Sdk\ReplayStack;
use ReplayStack\Sdk\Runtime\ProcessGuards;
use Slim\Factory\AppFactory;

$client = new ReplayStack(new Config(
    apiKey: getenv('REPLAYSTACK_API_KEY'),
    environment: getenv('APP_ENV') ?: 'production',
    serviceName: 'orders-api',
));

ProcessGuards::install($client);

$app = AppFactory::create();
$app->addRoutingMiddleware();
$app->add(new ReplayStackMiddleware($client, new MiddlewareOptions(
    ignoredPaths: ['/health', '/metrics', '/internal/*'],
    captureRequestBody: true,
    captureResponseBody: false,
)));

$app->get('/users/{id}', \App\Handler\GetUser::class);
$app->run();
```

## Mezzio / pure PSR-15

```php
use ReplayStack\Sdk\Integrations\Psr15\ReplayStackMiddleware;

$pipeline->pipe(new ReplayStackMiddleware($client));
```

## Options

```php
new MiddlewareOptions(
    captureRequestBody:  true,
    captureResponseBody: true,
    captureHeaders:      true,
    ignoredPaths:        ['/health', '/internal/*'],
    getTraceId:          fn (ServerRequestInterface $r) => $r->getHeaderLine('x-request-id') ?: null,
    shouldCapture:       fn (array $ctx) => $ctx['statusCode'] >= 400 || $ctx['executionTimeMs'] > 1000,
);
```

`shouldCapture` is called *after* the handler has run; returning `false` skips
the capture but still propagates the `x-trace-id` response header.

## Trace ID propagation

1. The middleware looks at the `x-trace-id` request header, or the value
   returned by `getTraceId`, or generates a UUID v4.
2. It echoes the same value back as `x-trace-id` on the response.
3. Every event captured by the middleware uses this `traceId`.

## Streaming responses

If the response body is non-seekable or doesn't smell like JSON, the SDK
captures a short truncated string preview instead of the full body. The
request continues to stream normally.
