<?php

declare(strict_types=1);

namespace ReplayStack\Sdk;

use ReplayStack\Sdk\Transport\TransportInterface;

/**
 * Strongly-typed mirror of the TS SDK's `ReplayStackConfig`.
 *
 * Values default to `null` so the client can fall back to environment variables;
 * see {@see ReplayStack} for the resolution order.
 */
final class Config
{
    /**
     * @param array<int, string>|null $maskFields
     * @param array<int, string>|null $ignoredPaths
     * @param (callable(\Throwable): void)|null $onError
     * @param (callable(array<string, mixed>): void)|null $onQueueDrop
     */
    public function __construct(
        public ?string $apiKey = null,
        public ?string $endpoint = null,
        public ?string $ingestUrl = null,
        public ?string $serviceName = null,
        public ?string $environment = null,
        public ?string $appVersion = null,
        public ?string $commitHash = null,
        public ?bool $enabled = null,
        public ?float $timeoutSeconds = null,
        public ?int $maxRetries = null,
        public ?float $sampleRate = null,
        public ?bool $captureSuccess = null,
        public ?int $maxPayloadBytes = null,
        public ?array $maskFields = null,
        public ?array $ignoredPaths = null,
        public ?int $maxBreadcrumbs = null,
        public ?int $offlineQueueMax = null,
        public ?float $flushIntervalSeconds = null,
        public ?bool $flushOnShutdown = null,
        public mixed $onError = null,
        public mixed $onQueueDrop = null,
        public ?TransportInterface $transport = null,
    ) {
    }
}
