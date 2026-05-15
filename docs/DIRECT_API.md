# Direct API usage

If you don't want the HTTP middleware (queue workers, scheduled jobs, CLI
tools, custom RPC layers), call the client directly.

## Bootstrap

```php
use ReplayStack\Sdk\Config;
use ReplayStack\Sdk\ReplayStack;

$client = new ReplayStack(new Config(
    apiKey: getenv('REPLAYSTACK_API_KEY'),
    environment: 'production',
    serviceName: 'jobs-worker',
));
```

## Ingest endpoint

By default the client POSTs to:

```
https://api.replaystack.co/api/v1/ingest/events
```

Override with `endpoint` (host) or `ingestUrl` (full path).

## Canonical headers

Each request includes:

| Header | Purpose |
|---|---|
| `content-type: application/json` | always JSON |
| `x-tracereplay-api-key`           | legacy key header (kept for compatibility) |
| `x-replaystack-api-key`           | canonical key header |
| `x-replaystack-sdk: php`          | identifies the SDK |
| `x-replaystack-sdk-version: 1.0.3`| package version |

## Payload reference

Top-level fields. All keys use **camelCase** — the SDK normalises the snake
input automatically.

| Field | Type | Required | Notes |
|---|---|---|---|
| `eventType` | `"api" \| "queue" \| "webhook" \| "custom" \| "cron"` | yes | – |
| `status` | `"success" \| "failed" \| "warning" \| "pending"` | yes | – |
| `traceId` | string | auto | UUID v4; generated if missing |
| `method` | string | – | HTTP verb |
| `endpoint` | string | – | path only (`/items/1`); query stripped |
| `requestUrl` | string | – | absolute URL when known (truncated to 8 KiB) |
| `authMode` | string | auto | filled by `AuthDetection` when absent |
| `authScheme` | string | auto | e.g. `Bearer`, `x-api-key` |
| `statusCode` | int | – | – |
| `executionTimeMs` | int | – | – |
| `requestHeaders` | object | – | sensitive headers masked |
| `requestPayload` | any | – | masked + truncated |
| `responseHeaders` | object | – | – |
| `responsePayload` | any | – | – |
| `errorName` | string | – | exception class |
| `errorMessage` | string | – | – |
| `stackTrace` | string | – | full text |
| `stackFrames` | array | – | structured (`{fileName, lineNumber, functionName, columnNumber, raw}`) |
| `breadcrumbs` | array | – | structured `Breadcrumb[]` |
| `serviceName` | string | from config | – |
| `environment` | string | from config | – |
| `appVersion` | string | from config | – |
| `commitHash` | string | from config | – |
| `sourceIp` | string | – | – |
| `userAgent` | string | – | – |
| `logs` | array | – | structured `ReplayStackLog[]` |
| `metadata` | object | – | freeform |

The transformation flow inside `captureEvent` is:

1. snake → camelCase
2. `endpoint = normalizeEndpoint(endpoint)` (strip query / host)
3. ignore-path filter
4. sampling check
5. detect `authMode` / `authScheme` if absent
6. clone (JSON round-trip, with circular guard)
7. deep mask sensitive fields
8. UTF-8-truncate `requestUrl` to 8 KiB
9. truncate `requestPayload`, `responsePayload`, `requestHeaders`, `responseHeaders`
10. POST through the configured transport with retries
11. on terminal failure, enqueue offline

## Replacing the transport

```php
use ReplayStack\Sdk\Transport\TransportInterface;
use ReplayStack\Sdk\Transport\TransportResponse;

final class GuzzleTransport implements TransportInterface
{
    public function __construct(private \GuzzleHttp\Client $http) {}

    public function post(string $url, array $headers, array $payload, float $timeoutSeconds): TransportResponse
    {
        $resp = $this->http->post($url, [
            'headers' => $headers,
            'json' => $payload,
            'timeout' => $timeoutSeconds,
        ]);
        return new TransportResponse($resp->getStatusCode(), (string) $resp->getBody());
    }
}

$client = new ReplayStack(new Config(
    apiKey: '…',
    transport: new GuzzleTransport(new \GuzzleHttp\Client()),
));
```

Useful for swapping in async (Reactphp, AmphpHttpClient), buffering to disk,
or piping events to a side-channel during tests.
