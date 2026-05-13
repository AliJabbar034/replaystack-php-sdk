<?php

declare(strict_types=1);

namespace ReplayStack\Sdk\Integrations\Psr15;

use Psr\Http\Message\MessageInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use ReplayStack\Sdk\Context\BreadcrumbScope;
use ReplayStack\Sdk\Internal\ErrorDetails;
use ReplayStack\Sdk\Internal\UrlHelpers;
use ReplayStack\Sdk\ReplayStack;

/**
 * Framework-agnostic PSR-15 middleware. Works in Slim, Mezzio, and any other
 * PSR-15 compatible application.
 */
class ReplayStackMiddleware implements MiddlewareInterface
{
    private const DEFAULT_IGNORED_PATHS = ['/health', '/metrics', '/favicon.ico'];

    public function __construct(
        private readonly ReplayStack $client,
        private readonly MiddlewareOptions $options = new MiddlewareOptions(),
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $path = UrlHelpers::normalizeEndpoint($request->getUri()->getPath());
        $ignored = array_merge(self::DEFAULT_IGNORED_PATHS, $this->options->ignoredPaths ?? []);
        foreach ($ignored as $entry) {
            if ($entry === $path || ($entry !== '' && str_starts_with((string) $path, rtrim($entry, '*')))) {
                return $handler->handle($request);
            }
        }

        return BreadcrumbScope::run(function () use ($request, $handler, $path): ResponseInterface {
            $startedAt = (int) (microtime(true) * 1000);
            $method = $request->getMethod();

            $traceId = $this->options->getTraceId !== null
                ? ($this->options->getTraceId)($request)
                : null;
            if ($traceId === null || $traceId === '') {
                $existing = $request->getHeaderLine('x-trace-id');
                $traceId = $existing !== '' ? $existing : UrlHelpers::createTraceId();
            }

            $requestUrl = UrlHelpers::buildAbsoluteRequestUrlFromParts(
                pathWithQuery: (string) $request->getUri(),
                getHeader: fn (string $name): ?string => self::headerLine($request, $name),
                protocolFallback: $request->getUri()->getScheme() ?: null,
            );

            $requestBody = null;
            if ($this->options->captureRequestBody) {
                $requestBody = self::readBody($request);
            }

            $this->client->addBreadcrumb('HTTP request started', category: 'http', metadata: [
                'method' => $method,
                'endpoint' => $path,
            ]);

            try {
                $response = $handler->handle($request);
            } catch (\Throwable $exc) {
                $executionTimeMs = (int) (microtime(true) * 1000) - $startedAt;
                $details = ErrorDetails::fromError($exc);
                $this->client->addBreadcrumb('Unhandled exception captured', category: 'exception', level: 'error', metadata: [
                    'errorName' => $details['errorName'],
                    'errorMessage' => $details['errorMessage'],
                ]);
                $this->client->captureEvent([
                    'eventType' => 'api',
                    'method' => $method,
                    'endpoint' => $path,
                    'requestUrl' => $requestUrl,
                    'traceId' => $traceId,
                    'requestHeaders' => $this->options->captureHeaders ? self::headers($request) : null,
                    'requestPayload' => $requestBody,
                    'responsePayload' => ['message' => $details['errorMessage']],
                    'status' => 'failed',
                    'statusCode' => 500,
                    'executionTimeMs' => $executionTimeMs,
                    'errorName' => $details['errorName'],
                    'errorMessage' => $details['errorMessage'],
                    'stackTrace' => $details['stackTrace'],
                    'stackFrames' => $details['stackFrames'],
                    'sourceIp' => self::clientIp($request),
                    'userAgent' => $request->getHeaderLine('user-agent') ?: null,
                ]);
                throw $exc;
            }

            $executionTimeMs = (int) (microtime(true) * 1000) - $startedAt;
            $statusCode = $response->getStatusCode();
            $status = $statusCode >= 500 ? 'failed' : ($statusCode >= 400 ? 'warning' : 'success');

            $decision = true;
            if ($this->options->shouldCapture !== null) {
                try {
                    $decision = (bool) ($this->options->shouldCapture)([
                        'method' => $method,
                        'path' => $path,
                        'statusCode' => $statusCode,
                        'executionTimeMs' => $executionTimeMs,
                    ]);
                } catch (\Throwable) {
                    $decision = true;
                }
            }

            $response = $response->withHeader('x-trace-id', $traceId);
            if (!$decision) {
                return $response;
            }

            $responseBody = null;
            if ($this->options->captureResponseBody) {
                $responseBody = self::readBody($response);
            }

            $this->client->addBreadcrumb('HTTP request finished', category: 'http', level: $status === 'failed' ? 'error' : ($status === 'warning' ? 'warning' : 'info'), metadata: [
                'statusCode' => $statusCode,
                'executionTimeMs' => $executionTimeMs,
            ]);

            $this->client->captureEvent([
                'eventType' => 'api',
                'method' => $method,
                'endpoint' => $path,
                'requestUrl' => $requestUrl,
                'traceId' => $traceId,
                'requestHeaders' => $this->options->captureHeaders ? self::headers($request) : null,
                'requestPayload' => $requestBody,
                'responseHeaders' => $this->options->captureHeaders ? self::headers($response) : null,
                'responsePayload' => $responseBody,
                'status' => $status,
                'statusCode' => $statusCode,
                'executionTimeMs' => $executionTimeMs,
                'sourceIp' => self::clientIp($request),
                'userAgent' => $request->getHeaderLine('user-agent') ?: null,
            ]);

            return $response;
        });
    }

    /**
     * @return array<string, array<int, string>>
     */
    private static function headers(MessageInterface $message): array
    {
        return $message->getHeaders();
    }

    private static function headerLine(ServerRequestInterface $request, string $name): ?string
    {
        $line = $request->getHeaderLine($name);
        return $line === '' ? null : $line;
    }

    private static function clientIp(ServerRequestInterface $request): ?string
    {
        $params = $request->getServerParams();
        $candidate = $params['REMOTE_ADDR'] ?? null;
        return is_string($candidate) && $candidate !== '' ? $candidate : null;
    }

    private static function readBody(MessageInterface $message): mixed
    {
        $stream = $message->getBody();
        try {
            if ($stream->isSeekable()) {
                $stream->rewind();
            }
            $contents = $stream->getContents();
            if ($stream->isSeekable()) {
                $stream->rewind();
            }
        } catch (\Throwable) {
            return null;
        }
        if ($contents === '') {
            return null;
        }
        $trimmed = ltrim($contents);
        if ($trimmed !== '' && ($trimmed[0] === '{' || $trimmed[0] === '[')) {
            try {
                /** @var mixed $decoded */
                $decoded = json_decode($contents, true, 32, JSON_THROW_ON_ERROR);
                return $decoded;
            } catch (\JsonException) {
                // fall through
            }
        }
        return mb_substr($contents, 0, 5000);
    }
}
