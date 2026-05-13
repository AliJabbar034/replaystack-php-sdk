<?php

declare(strict_types=1);

namespace ReplayStack\Sdk\Tests\Integration;

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use ReplayStack\Sdk\Config;
use ReplayStack\Sdk\Integrations\Psr15\MiddlewareOptions;
use ReplayStack\Sdk\Integrations\Psr15\ReplayStackMiddleware;
use ReplayStack\Sdk\ReplayStack;
use ReplayStack\Sdk\Tests\Unit\Support\InMemoryTransport;

final class Psr15MiddlewareTest extends TestCase
{
    public function testCapturesSuccessfulRequest(): void
    {
        $transport = new InMemoryTransport();
        $client = new ReplayStack(new Config(apiKey: 'k', flushOnShutdown: false, transport: $transport));
        $middleware = new ReplayStackMiddleware($client);

        $request = (new ServerRequest('GET', 'https://example.test/items/1?foo=bar'))
            ->withHeader('host', 'example.test')
            ->withHeader('x-forwarded-proto', 'https');

        $factory = new Psr17Factory();
        $handler = new class($factory->createResponse(200)->withHeader('Content-Type', 'application/json')) implements RequestHandlerInterface {
            public function __construct(private ResponseInterface $response)
            {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $body = $this->response->getBody();
                $body->write('{"ok":true}');
                return $this->response;
            }
        };

        $response = $middleware->process($request, $handler);
        self::assertSame(200, $response->getStatusCode());
        self::assertNotEmpty($response->getHeaderLine('x-trace-id'));

        self::assertCount(1, $transport->requests);
        $payload = $transport->requests[0]['payload'];
        self::assertSame('api', $payload['eventType']);
        self::assertSame('/items/1', $payload['endpoint']);
        self::assertSame('https://example.test/items/1?foo=bar', $payload['requestUrl']);
        self::assertSame(200, $payload['statusCode']);
        self::assertNotEmpty($payload['breadcrumbs']);
    }

    public function testIgnoredHealthRoute(): void
    {
        $transport = new InMemoryTransport();
        $client = new ReplayStack(new Config(apiKey: 'k', flushOnShutdown: false, transport: $transport));
        $middleware = new ReplayStackMiddleware($client);

        $factory = new Psr17Factory();
        $handler = new class($factory->createResponse(200)) implements RequestHandlerInterface {
            public function __construct(private ResponseInterface $response)
            {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return $this->response;
            }
        };
        $middleware->process(new ServerRequest('GET', '/health'), $handler);
        self::assertCount(0, $transport->requests);
    }

    public function testCapturesUnhandledExceptionAndRethrows(): void
    {
        $transport = new InMemoryTransport();
        $client = new ReplayStack(new Config(apiKey: 'k', flushOnShutdown: false, transport: $transport));
        $middleware = new ReplayStackMiddleware($client, new MiddlewareOptions(captureRequestBody: false));

        $handler = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                throw new \LogicException('nope');
            }
        };

        $request = (new ServerRequest('POST', 'https://example.test/api/things'))
            ->withHeader('host', 'example.test');

        try {
            $middleware->process($request, $handler);
            self::fail('expected exception');
        } catch (\LogicException) {
            // expected
        }

        self::assertCount(1, $transport->requests);
        $payload = $transport->requests[0]['payload'];
        self::assertSame('failed', $payload['status']);
        self::assertSame(500, $payload['statusCode']);
        self::assertSame(\LogicException::class, $payload['errorName']);
    }
}
