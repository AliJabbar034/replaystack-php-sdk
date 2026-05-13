<?php

declare(strict_types=1);

namespace ReplayStack\Sdk\Tests\Unit\Support;

use ReplayStack\Sdk\Transport\TransportInterface;
use ReplayStack\Sdk\Transport\TransportResponse;

final class InMemoryTransport implements TransportInterface
{
    /** @var array<int, array{url: string, headers: array<string, string>, payload: array<string, mixed>}> */
    public array $requests = [];
    /** @var array<int, \Throwable> */
    public array $throwQueue = [];
    public int $statusCode = 200;
    /** @var array<string, mixed> */
    public array $responseBody = ['success' => true, 'message' => 'ok'];

    public function post(string $url, array $headers, array $payload, float $timeoutSeconds): TransportResponse
    {
        $this->requests[] = ['url' => $url, 'headers' => $headers, 'payload' => $payload];
        if ($this->throwQueue !== []) {
            throw array_shift($this->throwQueue);
        }
        $body = json_encode($this->responseBody) ?: '{}';
        return new TransportResponse($this->statusCode, $body);
    }
}
