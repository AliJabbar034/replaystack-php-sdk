<?php

declare(strict_types=1);

namespace ReplayStack\Sdk\Tests\Unit;

use PHPUnit\Framework\TestCase;
use ReplayStack\Sdk\Config;
use ReplayStack\Sdk\Enums\AuthMode;
use ReplayStack\Sdk\ReplayStack;
use ReplayStack\Sdk\Tests\Unit\Support\InMemoryTransport;

final class ClientTest extends TestCase
{
    public function testMissingApiKeyThrows(): void
    {
        putenv('REPLAYSTACK_API_KEY');
        unset($_ENV['REPLAYSTACK_API_KEY']);
        $this->expectException(\InvalidArgumentException::class);
        new ReplayStack();
    }

    public function testCaptureSendsToIngest(): void
    {
        $t = new InMemoryTransport();
        $client = $this->client($t);
        $resp = $client->captureEvent([
            'event_type' => 'api',
            'status' => 'success',
            'method' => 'GET',
            'endpoint' => '/items/1?foo=bar',
            'statusCode' => 200,
        ]);
        self::assertNotNull($resp);
        self::assertTrue($resp->success);
        self::assertCount(1, $t->requests);
        $payload = $t->requests[0]['payload'];
        self::assertSame('/items/1', $payload['endpoint']);
        self::assertSame('api', $payload['eventType']);
        self::assertNotEmpty($payload['traceId']);
    }

    public function testCaptureRespectsIgnoredPaths(): void
    {
        $t = new InMemoryTransport();
        $client = $this->client($t, ['ignored_paths' => ['/health']]);
        $client->captureEvent(['endpoint' => '/health', 'status' => 'success']);
        self::assertCount(0, $t->requests);
    }

    public function testCaptureMasksSensitiveFields(): void
    {
        $t = new InMemoryTransport();
        $client = $this->client($t);
        $client->captureEvent([
            'endpoint' => '/login',
            'status' => 'success',
            'request_payload' => ['username' => 'a', 'password' => 'hunter2'],
        ]);
        $payload = $t->requests[0]['payload'];
        self::assertSame('a', $payload['requestPayload']['username']);
        self::assertSame('[MASKED]', $payload['requestPayload']['password']);
    }

    public function testCaptureDetectsAuthMode(): void
    {
        $t = new InMemoryTransport();
        $client = $this->client($t);
        $client->captureEvent([
            'endpoint' => '/me',
            'status' => 'success',
            'request_headers' => ['authorization' => 'Bearer abc'],
        ]);
        $payload = $t->requests[0]['payload'];
        self::assertSame(AuthMode::Bearer->value, $payload['authMode']);
        self::assertSame('Bearer', $payload['authScheme']);
    }

    public function testOfflineQueueDrainsOnFlush(): void
    {
        $t = new InMemoryTransport();
        $t->throwQueue = [new \RuntimeException('network down')];
        $client = $this->client($t, ['max_retries' => 0]);
        $client->captureEvent(['endpoint' => '/x', 'status' => 'failed', 'statusCode' => 500]);
        self::assertCount(1, $t->requests);

        $client->flush();
        self::assertCount(2, $t->requests);
        self::assertSame('/x', $t->requests[1]['payload']['endpoint']);
    }

    public function testCloseStopsAcceptingEvents(): void
    {
        $t = new InMemoryTransport();
        $client = $this->client($t);
        $client->close();
        $client->captureEvent(['endpoint' => '/x', 'status' => 'success']);
        self::assertCount(0, $t->requests);
    }

    public function testBreadcrumbsAttachToEvent(): void
    {
        $t = new InMemoryTransport();
        $client = $this->client($t);
        $client->addBreadcrumb('first');
        $client->addBreadcrumb('second', 'http', 'info', ['k' => 'v']);
        $client->captureEvent(['endpoint' => '/x', 'status' => 'success']);
        $payload = $t->requests[0]['payload'];
        self::assertCount(2, $payload['breadcrumbs']);
        self::assertSame('first', $payload['breadcrumbs'][0]['message']);
        self::assertSame('http', $payload['breadcrumbs'][1]['category']);
    }

    public function testCaptureExceptionAttachesStack(): void
    {
        $t = new InMemoryTransport();
        $client = $this->client($t);
        try {
            throw new \LogicException('bad');
        } catch (\LogicException $e) {
            $client->captureException($e, ['endpoint' => '/boom']);
        }
        self::assertCount(1, $t->requests);
        $payload = $t->requests[0]['payload'];
        self::assertSame('failed', $payload['status']);
        self::assertSame(\LogicException::class, $payload['errorName']);
        self::assertNotEmpty($payload['stackFrames']);
    }

    public function testHeadersIncludeApiKey(): void
    {
        $t = new InMemoryTransport();
        $client = $this->client($t);
        $client->captureEvent(['endpoint' => '/x', 'status' => 'success']);
        $headers = $t->requests[0]['headers'];
        self::assertSame('test-key', $headers['x-tracereplay-api-key']);
        self::assertSame('test-key', $headers['x-replaystack-api-key']);
        self::assertSame('php', $headers['x-replaystack-sdk']);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function client(InMemoryTransport $transport, array $overrides = []): ReplayStack
    {
        $defaults = [
            'apiKey' => 'test-key',
            'flushOnShutdown' => false,
            'sampleRate' => 1.0,
        ];
        $config = new Config(
            apiKey: $defaults['apiKey'],
            sampleRate: $defaults['sampleRate'],
            flushOnShutdown: $defaults['flushOnShutdown'],
            transport: $transport,
        );
        foreach ($overrides as $key => $value) {
            $camel = lcfirst(str_replace('_', '', ucwords($key, '_')));
            if (property_exists($config, $camel)) {
                $config->$camel = $value;
            } elseif (property_exists($config, $key)) {
                $config->$key = $value;
            }
        }
        return new ReplayStack($config);
    }
}
