<?php

declare(strict_types=1);

namespace ReplayStack\Sdk\Transport;

/**
 * Minimal abstraction for sending an ingest request. Implement this in tests
 * or to plug in Guzzle / Symfony HttpClient / etc.
 */
interface TransportInterface
{
    /**
     * @param array<string, string> $headers
     * @param array<string, mixed>  $payload
     */
    public function post(string $url, array $headers, array $payload, float $timeoutSeconds): TransportResponse;
}
