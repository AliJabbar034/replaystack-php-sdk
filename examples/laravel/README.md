# Laravel Example

## 1. Install the SDK

```bash
composer require replaystack/sdk
```

Laravel's package discovery will register
`ReplayStack\Sdk\Integrations\Laravel\ReplayStackServiceProvider` and the
`ReplayStack` facade automatically.

## 2. Publish the config

```bash
php artisan vendor:publish --tag=replaystack-config
```

This drops `config/replaystack.php` into your app.

## 3. Set environment variables

```dotenv
REPLAYSTACK_API_KEY=rs_live_xxxxxxxxxxxxxxxx
REPLAYSTACK_ENVIRONMENT=production
REPLAYSTACK_SAMPLE_RATE=1.0
```

## 4. (Optional) custom usage

```php
use ReplayStack\Sdk\Integrations\Laravel\Facades\ReplayStack;

ReplayStack::addBreadcrumb('checkout started', 'http', 'info', ['orderId' => $order->id]);

try {
    $this->processPayment($order);
} catch (\Throwable $e) {
    ReplayStack::captureException($e, ['endpoint' => '/checkout', 'statusCode' => 500]);
    throw $e;
}
```

## What you get out of the box

- Global HTTP middleware capturing every non-ignored request/response
- Automatic `x-trace-id` propagation
- Sensitive header / payload field masking
- `flush()` on shutdown so events aren't lost
- Process guards for uncaught exceptions and fatal errors
