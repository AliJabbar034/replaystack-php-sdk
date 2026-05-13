# Symfony integration

## Install

```bash
composer require replaystack/sdk
```

## Register the bundle

`config/bundles.php`:

```php
return [
    // ... your existing bundles ...
    ReplayStack\Sdk\Integrations\Symfony\ReplayStackBundle::class => ['all' => true],
];
```

## Configure

`config/packages/replaystack.yaml`:

```yaml
replaystack:
    api_key:        '%env(REPLAYSTACK_API_KEY)%'
    endpoint:       '%env(default::REPLAYSTACK_ENDPOINT)%'
    environment:    '%env(APP_ENV)%'
    service_name:   '%env(default::APP_NAME)%'
    sample_rate:    1.0
    capture_success: true
    mask_fields:    ['phone_number', 'ssn']
    ignored_paths:  ['/internal*']
    middleware:
        enabled: true
        ignored_paths: ['/health', '/metrics', '/favicon.ico']
```

## DI services

| ID | Class | Description |
|---|---|---|
| `replaystack.client` | `ReplayStack\Sdk\ReplayStack` | The client (public, auto-wireable) |
| `replaystack.event_subscriber` | `ReplayStackEventSubscriber` | Kernel listener (added when `middleware.enabled: true`) |

Inject the client by type:

```php
use ReplayStack\Sdk\ReplayStack;

final class CheckoutController
{
    public function __construct(private ReplayStack $replayStack) {}

    public function __invoke(Request $request): Response
    {
        $this->replayStack->addBreadcrumb('checkout.start', 'http');
        // ...
    }
}
```

## How the subscriber works

The subscriber listens to:

| Event | Priority | What it does |
|---|---|---|
| `kernel.request`   | `4096`   | Pushes a fresh `BreadcrumbScope`, generates / reads `x-trace-id`, snapshots request payload |
| `kernel.exception` | `4096`   | Remembers the throwable so the response/terminate paths know to mark `status=failed` |
| `kernel.response`  | `-4096`  | Sets `x-trace-id` on the outgoing response |
| `kernel.terminate` | `-4096`  | Sends the captured event with `responsePayload`, `executionTimeMs`, and breadcrumbs, then pops the scope |

`kernel.terminate` runs *after* the response is sent, so capture has zero
user-visible latency impact under `php-fpm`/SAPI workers.

## Custom usage

The service container also exposes a global `ReplayStack` alias:

```yaml
services:
    App\:
        resource: '../src/'
        bind:
            ReplayStack\Sdk\ReplayStack: '@replaystack.client'
```
