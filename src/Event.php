<?php

declare(strict_types=1);

namespace ReplayStack\Sdk;

use ReplayStack\Sdk\Enums\AuthMode;
use ReplayStack\Sdk\Enums\EventStatus;
use ReplayStack\Sdk\Enums\EventType;

/**
 * Captured event payload. The SDK builds this internally and serializes it
 * to the camelCase shape expected by the TraceReplay ingest API.
 */
final class Event
{
    /**
     * @param array<string, mixed>|null $requestHeaders
     * @param array<string, mixed>|null $responseHeaders
     * @param array<int, array<string, mixed>>|null $stackFrames
     * @param array<int, array<string, mixed>>|null $breadcrumbs
     * @param array<int, array<string, mixed>>|null $logs
     * @param array<string, mixed>|null $metadata
     */
    public function __construct(
        public readonly EventType $eventType,
        public readonly EventStatus $status,
        public readonly ?string $method = null,
        public readonly ?string $endpoint = null,
        public readonly ?string $requestUrl = null,
        public readonly ?string $traceId = null,
        public readonly ?AuthMode $authMode = null,
        public readonly ?string $authScheme = null,
        public readonly ?array $requestHeaders = null,
        public readonly mixed $requestPayload = null,
        public readonly ?array $responseHeaders = null,
        public readonly mixed $responsePayload = null,
        public readonly ?int $statusCode = null,
        public readonly ?int $executionTimeMs = null,
        public readonly ?string $errorName = null,
        public readonly ?string $errorMessage = null,
        public readonly ?string $stackTrace = null,
        public readonly ?array $stackFrames = null,
        public readonly ?array $breadcrumbs = null,
        public readonly ?string $serviceName = null,
        public readonly ?string $environment = null,
        public readonly ?string $appVersion = null,
        public readonly ?string $commitHash = null,
        public readonly ?string $sourceIp = null,
        public readonly ?string $userAgent = null,
        public readonly ?array $logs = null,
        public readonly ?array $metadata = null,
    ) {
    }

    /**
     * Wire-format dump (camelCase keys, `null` fields elided).
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $candidates = [
            'eventType' => $this->eventType->value,
            'status' => $this->status->value,
            'method' => $this->method,
            'endpoint' => $this->endpoint,
            'requestUrl' => $this->requestUrl,
            'traceId' => $this->traceId,
            'authMode' => $this->authMode?->value,
            'authScheme' => $this->authScheme,
            'requestHeaders' => $this->requestHeaders,
            'requestPayload' => $this->requestPayload,
            'responseHeaders' => $this->responseHeaders,
            'responsePayload' => $this->responsePayload,
            'statusCode' => $this->statusCode,
            'executionTimeMs' => $this->executionTimeMs,
            'errorName' => $this->errorName,
            'errorMessage' => $this->errorMessage,
            'stackTrace' => $this->stackTrace,
            'stackFrames' => $this->stackFrames,
            'breadcrumbs' => $this->breadcrumbs,
            'serviceName' => $this->serviceName,
            'environment' => $this->environment,
            'appVersion' => $this->appVersion,
            'commitHash' => $this->commitHash,
            'sourceIp' => $this->sourceIp,
            'userAgent' => $this->userAgent,
            'logs' => $this->logs,
            'metadata' => $this->metadata,
        ];

        $out = [];
        foreach ($candidates as $key => $value) {
            if ($value !== null) {
                $out[$key] = $value;
            }
        }
        return $out;
    }
}
