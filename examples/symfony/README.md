# Symfony Example

## 1. Install the SDK

```bash
composer require replaystack/sdk
```

## 2. Register the bundle

Add it to `config/bundles.php`:

```php
return [
    // ...
    ReplayStack\Sdk\Integrations\Symfony\ReplayStackBundle::class => ['all' => true],
];
```

## 3. Configure it (YAML)

`config/packages/replaystack.yaml`:

```yaml
replaystack:
    api_key: '%env(REPLAYSTACK_API_KEY)%'
    environment: '%env(APP_ENV)%'
    service_name: '%env(APP_NAME)%'
    sample_rate: 1.0
    ignored_paths:
        - '/healthcheck'
    middleware:
        enabled: true
        ignored_paths: ['/health', '/metrics', '/favicon.ico']
```

## 4. Use the client

You can inject `ReplayStack\Sdk\ReplayStack` anywhere via type-hinted DI:

```php
use ReplayStack\Sdk\ReplayStack;

final class CheckoutController
{
    public function __construct(private ReplayStack $replayStack) {}

    public function __invoke(Request $request): Response
    {
        $this->replayStack->addBreadcrumb('starting checkout', 'http');
        // ... your logic
    }
}
```

The HttpKernel subscriber registered by the bundle already captures every
non-ignored request, attaches breadcrumbs, propagates `x-trace-id`, and masks
sensitive data — so day-to-day code doesn't have to call `captureEvent` itself.
