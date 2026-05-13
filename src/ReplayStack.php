<?php

declare(strict_types=1);

namespace ReplayStack\Sdk;

use ReplayStack\Sdk\Context\BreadcrumbScope;
use ReplayStack\Sdk\Enums\AuthMode;
use ReplayStack\Sdk\Enums\EventStatus;
use ReplayStack\Sdk\Enums\EventType;
use ReplayStack\Sdk\Enums\LogLevel;
use ReplayStack\Sdk\Internal\AuthDetection;
use ReplayStack\Sdk\Internal\ErrorDetails;
use ReplayStack\Sdk\Internal\Masking;
use ReplayStack\Sdk\Internal\Sampling;
use ReplayStack\Sdk\Internal\Truncation;
use ReplayStack\Sdk\Internal\UrlHelpers;
use ReplayStack\Sdk\Transport\CurlTransport;
use ReplayStack\Sdk\Transport\TransportInterface;

/**
 * ReplayStack PHP SDK client. Mirrors the TS SDK's `ReplayStack` surface
 * (capture_event, capture_exception, add_breadcrumb, flush, close, offline
 * queue) with PHP-flavored ergonomics.
 */
final class ReplayStack
{
    public const SDK_NAME = 'php';
    public const SDK_VERSION = '1.0.0';
    public const DEFAULT_ENDPOINT = 'https://api.replaystack.co';
    public const DEFAULT_INGEST_PATH = '/api/v1/ingest/events';
    public const DEFAULT_TIMEOUT_SECONDS = 2.5;
    public const DEFAULT_RETRIES = 1;
    public const DEFAULT_MAX_PAYLOAD_SIZE = 524288;
    public const DEFAULT_MAX_BREADCRUMBS = 50;
    public const DEFAULT_OFFLINE_QUEUE_MAX = 100;

    private readonly string $apiKey;
    private readonly string $endpoint;
    private readonly string $ingestUrl;
    private readonly ?string $serviceName;
    private readonly string $environment;
    private readonly ?string $appVersion;
    private readonly ?string $commitHash;

    private readonly bool $enabled;
    private readonly float $timeoutSeconds;
    private readonly int $maxRetries;
    private readonly float $sampleRate;
    private readonly bool $captureSuccess;
    private readonly int $maxPayloadBytes;
    /** @var array<int, string> */
    private readonly array $maskFields;
    /** @var array<int, string> */
    private readonly array $ignoredPaths;
    private readonly int $maxBreadcrumbs;
    private readonly int $offlineQueueMax;
    private readonly float $flushIntervalSeconds;
    private readonly bool $flushOnShutdown;

    /** @var (callable(\Throwable): void)|null */
    private $onError;
    /** @var (callable(array<string, mixed>): void)|null */
    private $onQueueDrop;

    private readonly TransportInterface $transport;

    /** @var array<int, Breadcrumb> */
    private array $breadcrumbs = [];
    /** @var array<int, array<string, mixed>> */
    private array $offlineQueue = [];
    private bool $closed = false;
    private bool $drainMode = false;
    private bool $shutdownHandlerRegistered = false;
    private float $lastFlushAt = 0.0;

    public function __construct(Config|array|string|null $config = null)
    {
        $config = $this->normalizeConfig($config);

        $apiKey = $config->apiKey ?? self::env('REPLAYSTACK_API_KEY');
        if ($apiKey === null || $apiKey === '') {
            throw new \InvalidArgumentException('ReplayStack apiKey is required.');
        }
        $this->apiKey = $apiKey;

        $baseEndpoint = rtrim($config->endpoint ?? self::env('REPLAYSTACK_ENDPOINT') ?? self::DEFAULT_ENDPOINT, '/');
        $this->endpoint = $baseEndpoint;
        $this->ingestUrl = $config->ingestUrl
            ?? self::env('REPLAYSTACK_INGEST_URL')
            ?? ($baseEndpoint . self::DEFAULT_INGEST_PATH);

        $this->serviceName = $config->serviceName ?? self::env('REPLAYSTACK_SERVICE_NAME');
        $this->environment = $config->environment
            ?? self::env('REPLAYSTACK_ENVIRONMENT')
            ?? self::env('APP_ENV')
            ?? 'development';
        $this->appVersion = $config->appVersion ?? self::env('REPLAYSTACK_APP_VERSION') ?? self::env('APP_VERSION');
        $this->commitHash = $config->commitHash ?? self::env('REPLAYSTACK_COMMIT_HASH') ?? self::env('COMMIT_HASH');

        $this->enabled = $config->enabled ?? self::envBool('REPLAYSTACK_ENABLED', true);
        $this->timeoutSeconds = $config->timeoutSeconds
            ?? (self::envFloat('REPLAYSTACK_TIMEOUT_MS') !== null
                ? self::envFloat('REPLAYSTACK_TIMEOUT_MS', 0.0) / 1000.0
                : self::DEFAULT_TIMEOUT_SECONDS);
        $this->maxRetries = $config->maxRetries ?? self::envInt('REPLAYSTACK_RETRIES', self::DEFAULT_RETRIES);
        $this->sampleRate = $config->sampleRate ?? self::envFloat('REPLAYSTACK_SAMPLE_RATE', 1.0);
        $this->captureSuccess = $config->captureSuccess ?? self::envBool('REPLAYSTACK_CAPTURE_SUCCESS', true);
        $this->maxPayloadBytes = $config->maxPayloadBytes ?? self::envInt('REPLAYSTACK_MAX_PAYLOAD_SIZE_BYTES', self::DEFAULT_MAX_PAYLOAD_SIZE);
        $this->maskFields = $config->maskFields ?? [];
        $this->ignoredPaths = $config->ignoredPaths ?? [];
        $this->maxBreadcrumbs = $config->maxBreadcrumbs ?? self::envInt('REPLAYSTACK_MAX_BREADCRUMBS', self::DEFAULT_MAX_BREADCRUMBS);
        $this->offlineQueueMax = $config->offlineQueueMax ?? self::envInt('REPLAYSTACK_OFFLINE_QUEUE_MAX', self::DEFAULT_OFFLINE_QUEUE_MAX);
        $this->flushIntervalSeconds = $config->flushIntervalSeconds
            ?? (self::envFloat('REPLAYSTACK_FLUSH_INTERVAL_MS') !== null
                ? self::envFloat('REPLAYSTACK_FLUSH_INTERVAL_MS', 0.0) / 1000.0
                : 0.0);
        $this->flushOnShutdown = $config->flushOnShutdown ?? true;

        $this->onError = is_callable($config->onError) ? $config->onError : null;
        $this->onQueueDrop = is_callable($config->onQueueDrop) ? $config->onQueueDrop : null;

        $this->transport = $config->transport ?? new CurlTransport();

        if ($this->flushOnShutdown) {
            $this->registerShutdownHandler();
        }
    }

    // ----------------------------------------------------------------- API

    /**
     * Append a breadcrumb. Uses the active request scope when available, else a
     * per-client list.
     *
     * @param array<string, mixed>|null $metadata
     */
    public function addBreadcrumb(
        string $message,
        ?string $category = null,
        LogLevel|string $level = LogLevel::Info,
        ?array $metadata = null,
    ): void {
        if ($message === '') {
            return;
        }
        $crumb = new Breadcrumb(
            message: $message,
            timestamp: gmdate('Y-m-d\TH:i:s\Z'),
            category: $category,
            level: $level instanceof LogLevel ? $level : (LogLevel::tryFrom($level) ?? LogLevel::Info),
            metadata: $metadata,
        );

        if (BreadcrumbScope::add($crumb, $this->maxBreadcrumbs)) {
            return;
        }
        $this->breadcrumbs[] = $crumb;
        if (count($this->breadcrumbs) > $this->maxBreadcrumbs) {
            $this->breadcrumbs = array_slice($this->breadcrumbs, -1 * $this->maxBreadcrumbs);
        }
    }

    public function clearBreadcrumbs(): void
    {
        if (BreadcrumbScope::clear()) {
            return;
        }
        $this->breadcrumbs = [];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getBreadcrumbs(): array
    {
        $scoped = BreadcrumbScope::get();
        if ($scoped !== null) {
            return $scoped;
        }
        return array_map(static fn (Breadcrumb $b): array => $b->toArray(), $this->breadcrumbs);
    }

    /**
     * Capture a single event.
     *
     * Accepts either an `Event` instance or a kwargs-style associative array with
     * camelCase or snake_case keys (e.g. `event_type` or `eventType`).
     *
     * @param Event|array<string, mixed> $event
     */
    public function captureEvent(Event|array $event): ?CaptureResponse
    {
        try {
            if ($this->closed || !$this->enabled) {
                return null;
            }
            $kwargs = $event instanceof Event ? null : $event;
            $endpointRaw = $event instanceof Event ? $event->endpoint : ($kwargs['endpoint'] ?? null);
            $statusRaw = $event instanceof Event
                ? $event->status->value
                : ($kwargs['status'] ?? 'success');

            $endpoint = $endpointRaw !== null ? UrlHelpers::normalizeEndpoint($endpointRaw) : null;
            if (Sampling::shouldIgnorePath($endpoint, $this->ignoredPaths)) {
                return null;
            }
            if (!Sampling::shouldSample($this->sampleRate)) {
                return null;
            }
            if ($statusRaw === EventStatus::Success->value && !$this->captureSuccess) {
                return null;
            }

            $built = $event instanceof Event
                ? $event
                : $this->buildEvent($kwargs ?? [], $endpoint);

            $payload = $this->preparePayload($built, $endpoint);
            return $this->sendWithRetry($payload);
        } catch (\Throwable $exc) {
            $this->reportInternalError($exc);
            return null;
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    public function captureException(\Throwable $exception, array $context = []): ?CaptureResponse
    {
        $details = ErrorDetails::fromError($exception);
        $payload = array_merge(
            [
                'eventType' => $context['eventType'] ?? $context['event_type'] ?? EventType::Custom->value,
                'status' => EventStatus::Failed->value,
                'statusCode' => $context['statusCode'] ?? $context['status_code'] ?? 500,
                'errorName' => $details['errorName'],
                'errorMessage' => $details['errorMessage'],
                'stackTrace' => $details['stackTrace'],
                'stackFrames' => $details['stackFrames'],
            ],
            $context,
        );
        return $this->captureEvent($payload);
    }

    /**
     * Drain the offline queue synchronously. Safe to call repeatedly.
     */
    public function flush(?float $timeoutSeconds = null): void
    {
        $deadline = $timeoutSeconds !== null ? microtime(true) + $timeoutSeconds : null;
        $this->drainOfflineQueue($deadline);
        $this->lastFlushAt = microtime(true);
    }

    /**
     * Stop accepting events, drain the offline queue, mark the client closed.
     */
    public function close(?float $timeoutSeconds = null): void
    {
        if ($this->closed) {
            $this->flush($timeoutSeconds);
            return;
        }
        $this->closed = true;
        $this->flush($timeoutSeconds);
    }

    /**
     * Periodic-flush helper for users that want to call it manually
     * (e.g. Laravel scheduled tasks or long-running workers).
     */
    public function maybeFlush(): void
    {
        if ($this->flushIntervalSeconds <= 0.0) {
            return;
        }
        if ((microtime(true) - $this->lastFlushAt) >= $this->flushIntervalSeconds) {
            $this->flush();
        }
    }

    public function isEnabled(): bool
    {
        return $this->enabled && !$this->closed;
    }

    public function getEndpoint(): string
    {
        return $this->endpoint;
    }

    public function getIngestUrl(): string
    {
        return $this->ingestUrl;
    }

    public function getEnvironment(): string
    {
        return $this->environment;
    }

    // ------------------------------------------------------------- internal

    private function normalizeConfig(Config|array|string|null $input): Config
    {
        if ($input === null) {
            return new Config();
        }
        if ($input instanceof Config) {
            return $input;
        }
        if (is_string($input)) {
            return new Config(apiKey: $input);
        }
        // Accept either snake_case or camelCase keys.
        $snake = [];
        foreach ($input as $key => $value) {
            $normalized = (string) preg_replace_callback(
                '/([A-Z])/',
                static fn (array $m): string => '_' . strtolower($m[1]),
                (string) $key,
            );
            $snake[ltrim($normalized, '_')] = $value;
        }
        // Map snake → camel by walking Config public properties.
        $config = new Config();
        $refl = new \ReflectionClass(Config::class);
        foreach ($refl->getProperties(\ReflectionProperty::IS_PUBLIC) as $prop) {
            $name = $prop->getName();
            $snakeKey = strtolower((string) preg_replace('/([A-Z])/', '_$1', $name));
            if (array_key_exists($snakeKey, $snake)) {
                $config->$name = $snake[$snakeKey];
            } elseif (array_key_exists($name, $input)) {
                $config->$name = $input[$name];
            }
        }
        return $config;
    }

    /**
     * @param array<string, mixed> $kwargs
     */
    private function buildEvent(array $kwargs, ?string $endpoint): Event
    {
        $eventTypeRaw = $kwargs['event_type'] ?? $kwargs['eventType'] ?? EventType::Custom->value;
        $statusRaw = $kwargs['status'] ?? EventStatus::Success->value;
        $authModeRaw = $kwargs['auth_mode'] ?? $kwargs['authMode'] ?? null;

        return new Event(
            eventType: $eventTypeRaw instanceof EventType ? $eventTypeRaw : (EventType::tryFrom((string) $eventTypeRaw) ?? EventType::Custom),
            status: $statusRaw instanceof EventStatus ? $statusRaw : (EventStatus::tryFrom((string) $statusRaw) ?? EventStatus::Success),
            method: self::strOrNull($kwargs['method'] ?? null),
            endpoint: $endpoint,
            requestUrl: self::strOrNull($kwargs['request_url'] ?? $kwargs['requestUrl'] ?? null),
            traceId: self::strOrNull($kwargs['trace_id'] ?? $kwargs['traceId'] ?? null),
            authMode: $authModeRaw instanceof AuthMode ? $authModeRaw : ($authModeRaw !== null ? AuthMode::tryFrom((string) $authModeRaw) : null),
            authScheme: self::strOrNull($kwargs['auth_scheme'] ?? $kwargs['authScheme'] ?? null),
            requestHeaders: self::arrayOrNull($kwargs['request_headers'] ?? $kwargs['requestHeaders'] ?? null),
            requestPayload: $kwargs['request_payload'] ?? $kwargs['requestPayload'] ?? null,
            responseHeaders: self::arrayOrNull($kwargs['response_headers'] ?? $kwargs['responseHeaders'] ?? null),
            responsePayload: $kwargs['response_payload'] ?? $kwargs['responsePayload'] ?? null,
            statusCode: self::intOrNull($kwargs['status_code'] ?? $kwargs['statusCode'] ?? null),
            executionTimeMs: self::intOrNull($kwargs['execution_time_ms'] ?? $kwargs['executionTimeMs'] ?? null),
            errorName: self::strOrNull($kwargs['error_name'] ?? $kwargs['errorName'] ?? null),
            errorMessage: self::strOrNull($kwargs['error_message'] ?? $kwargs['errorMessage'] ?? null),
            stackTrace: self::strOrNull($kwargs['stack_trace'] ?? $kwargs['stackTrace'] ?? null),
            stackFrames: self::arrayOrNull($kwargs['stack_frames'] ?? $kwargs['stackFrames'] ?? null),
            breadcrumbs: self::arrayOrNull($kwargs['breadcrumbs'] ?? null) ?? $this->getBreadcrumbs(),
            serviceName: self::strOrNull($kwargs['service_name'] ?? $kwargs['serviceName'] ?? $this->serviceName),
            environment: self::strOrNull($kwargs['environment'] ?? $this->environment),
            appVersion: self::strOrNull($kwargs['app_version'] ?? $kwargs['appVersion'] ?? $this->appVersion),
            commitHash: self::strOrNull($kwargs['commit_hash'] ?? $kwargs['commitHash'] ?? $this->commitHash),
            sourceIp: self::strOrNull($kwargs['source_ip'] ?? $kwargs['sourceIp'] ?? null),
            userAgent: self::strOrNull($kwargs['user_agent'] ?? $kwargs['userAgent'] ?? null),
            logs: self::arrayOrNull($kwargs['logs'] ?? null),
            metadata: self::arrayOrNull($kwargs['metadata'] ?? null),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function preparePayload(Event $event, ?string $endpoint): array
    {
        $payload = $event->toArray();
        if (!isset($payload['traceId']) || $payload['traceId'] === '') {
            $payload['traceId'] = UrlHelpers::createTraceId();
        }
        if ($endpoint !== null) {
            $payload['endpoint'] = $endpoint;
        }
        if (empty($payload['authMode'])) {
            $detected = AuthDetection::detect($payload['requestHeaders'] ?? null);
            $payload['authMode'] = $detected['mode']->value;
            if ($detected['scheme'] !== null && empty($payload['authScheme'])) {
                $payload['authScheme'] = $detected['scheme'];
            }
        }

        $cloned = Truncation::safeJsonClone($payload);
        if (!is_array($cloned)) {
            $cloned = $payload;
        }

        $masked = Masking::mask($cloned, $this->maskFields);
        if (!is_array($masked)) {
            $masked = $cloned;
        }

        $maxUrlBytes = min(8192, $this->maxPayloadBytes);
        if (isset($masked['requestUrl']) && is_string($masked['requestUrl'])) {
            $masked['requestUrl'] = UrlHelpers::truncateUtf8String($masked['requestUrl'], $maxUrlBytes);
        }
        foreach (['requestPayload', 'responsePayload', 'requestHeaders', 'responseHeaders'] as $field) {
            if (isset($masked[$field])) {
                $masked[$field] = Truncation::truncatePayload($masked[$field], $this->maxPayloadBytes);
            }
        }
        return $masked;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function sendWithRetry(array $payload): ?CaptureResponse
    {
        $lastError = null;
        for ($attempt = 0; $attempt <= $this->maxRetries; $attempt++) {
            try {
                return $this->send($payload);
            } catch (\Throwable $exc) {
                $lastError = $exc;
                if ($attempt < $this->maxRetries) {
                    usleep((int) (150 * ($attempt + 1) * 1000));
                }
            }
        }
        if ($lastError !== null) {
            $this->reportInternalError($lastError);
            if (!$this->drainMode) {
                $this->enqueueOffline($payload);
            }
        }
        return null;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function send(array $payload): CaptureResponse
    {
        $headers = [
            'Content-Type' => 'application/json',
            'x-tracereplay-api-key' => $this->apiKey,
            'x-replaystack-api-key' => $this->apiKey,
            'x-replaystack-sdk' => self::SDK_NAME,
            'x-replaystack-sdk-version' => self::SDK_VERSION,
        ];

        $response = $this->transport->post($this->ingestUrl, $headers, $payload, $this->timeoutSeconds);
        $decoded = $response->decodeJson();

        if (!$response->isOk()) {
            $message = is_array($decoded) && isset($decoded['message']) && is_string($decoded['message'])
                ? $decoded['message']
                : sprintf('ReplayStack ingestion failed with status %d', $response->statusCode);
            throw new \RuntimeException($message);
        }

        $data = is_array($decoded['data'] ?? null) ? $decoded['data'] : null;
        return new CaptureResponse(
            success: (bool) ($decoded['success'] ?? true),
            message: is_string($decoded['message'] ?? null) ? $decoded['message'] : null,
            data: $data,
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function enqueueOffline(array $payload): void
    {
        if ($this->closed || $this->drainMode || $this->offlineQueueMax <= 0) {
            return;
        }
        $this->offlineQueue[] = $payload;
        while (count($this->offlineQueue) > $this->offlineQueueMax) {
            array_shift($this->offlineQueue);
            if ($this->onQueueDrop !== null) {
                try {
                    ($this->onQueueDrop)(['reason' => 'max_queue_size']);
                } catch (\Throwable) {
                    // swallow — never let user hooks break the SDK
                }
            }
        }
    }

    private function drainOfflineQueue(?float $deadline): void
    {
        if ($this->offlineQueue === []) {
            return;
        }
        $this->drainMode = true;
        try {
            while ($this->offlineQueue !== []) {
                $payload = $this->offlineQueue[0];
                try {
                    $response = $this->send($payload);
                } catch (\Throwable) {
                    return;
                }
                if ($response === null) {
                    return;
                }
                array_shift($this->offlineQueue);
                if ($deadline !== null && microtime(true) >= $deadline) {
                    return;
                }
            }
        } finally {
            $this->drainMode = false;
        }
    }

    private function registerShutdownHandler(): void
    {
        if ($this->shutdownHandlerRegistered) {
            return;
        }
        $this->shutdownHandlerRegistered = true;
        $client = $this;
        register_shutdown_function(static function () use ($client): void {
            try {
                if (function_exists('fastcgi_finish_request')) {
                    @fastcgi_finish_request();
                }
                $client->flush(2.0);
            } catch (\Throwable) {
                // never propagate from shutdown
            }
        });
    }

    private function reportInternalError(\Throwable $error): void
    {
        if ($this->onError !== null) {
            try {
                ($this->onError)($error);
            } catch (\Throwable) {
                // swallow — never let the error hook escalate
            }
        }
    }

    // -------------------------------------------------------------- helpers

    private static function env(string $name): ?string
    {
        $value = getenv($name);
        if ($value === false) {
            $value = $_ENV[$name] ?? null;
        }
        if ($value === null || $value === '' || $value === false) {
            return null;
        }
        return is_string($value) ? $value : (string) $value;
    }

    private static function envBool(string $name, bool $default): bool
    {
        $raw = self::env($name);
        if ($raw === null) {
            return $default;
        }
        $lower = strtolower($raw);
        return !in_array($lower, ['0', 'false', 'no', 'off', ''], true);
    }

    private static function envFloat(string $name, ?float $default = null): ?float
    {
        $raw = self::env($name);
        if ($raw === null) {
            return $default;
        }
        return is_numeric($raw) ? (float) $raw : $default;
    }

    private static function envInt(string $name, int $default): int
    {
        $raw = self::env($name);
        if ($raw === null) {
            return $default;
        }
        return is_numeric($raw) ? (int) $raw : $default;
    }

    private static function strOrNull(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        return is_string($value) ? $value : (is_scalar($value) ? (string) $value : null);
    }

    private static function intOrNull(mixed $value): ?int
    {
        if ($value === null) {
            return null;
        }
        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function arrayOrNull(mixed $value): ?array
    {
        return is_array($value) ? $value : null;
    }
}
