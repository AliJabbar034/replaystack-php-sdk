<?php

declare(strict_types=1);

namespace ReplayStack\Sdk\Integrations\Laravel;

use Closure;
use Illuminate\Http\Request;
use ReplayStack\Sdk\Context\BreadcrumbScope;
use ReplayStack\Sdk\Internal\ErrorDetails;
use ReplayStack\Sdk\Internal\UrlHelpers;
use ReplayStack\Sdk\ReplayStack;
use Symfony\Component\HttpFoundation\Response;

/**
 * Laravel global HTTP middleware. Registered automatically by
 * {@see ReplayStackServiceProvider} when `replaystack.middleware.enabled` is true.
 */
final class ReplayStackMiddleware
{
    private const DEFAULT_IGNORED_PATHS = ['/health', '/metrics', '/favicon.ico'];

    public function __construct(private readonly ReplayStack $client)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $path = UrlHelpers::normalizeEndpoint('/' . ltrim($request->path(), '/'));
        $ignored = array_merge(
            self::DEFAULT_IGNORED_PATHS,
            (array) (function_exists('config') ? config('replaystack.middleware.ignored_paths', []) : []),
        );
        foreach ($ignored as $entry) {
            if ($entry === '') {
                continue;
            }
            $needle = str_ends_with($entry, '*') ? substr($entry, 0, -1) : $entry;
            if ($path === $entry || str_starts_with((string) $path, $needle)) {
                return $next($request);
            }
        }

        return BreadcrumbScope::run(function () use ($request, $next, $path): Response {
            $startedAt = (int) (microtime(true) * 1000);
            $traceId = $request->headers->get('x-trace-id') ?: UrlHelpers::createTraceId();
            $requestUrl = $request->fullUrl();

            $this->client->addBreadcrumb('HTTP request started', category: 'http', metadata: [
                'method' => $request->getMethod(),
                'endpoint' => $path,
            ]);

            $requestPayload = null;
            try {
                $requestPayload = $request->isJson() ? $request->json()->all() : ($request->getContent() ?: null);
            } catch (\Throwable) {
                $requestPayload = null;
            }

            try {
                $response = $next($request);
            } catch (\Throwable $exc) {
                $details = ErrorDetails::fromError($exc);
                $this->client->addBreadcrumb('Unhandled exception captured', category: 'exception', level: 'error', metadata: [
                    'errorName' => $details['errorName'],
                    'errorMessage' => $details['errorMessage'],
                ]);
                $this->client->captureEvent([
                    'eventType' => 'api',
                    'method' => $request->getMethod(),
                    'endpoint' => $path,
                    'requestUrl' => $requestUrl,
                    'traceId' => $traceId,
                    'requestHeaders' => $request->headers->all(),
                    'requestPayload' => $requestPayload,
                    'responsePayload' => ['message' => $details['errorMessage']],
                    'status' => 'failed',
                    'statusCode' => 500,
                    'executionTimeMs' => (int) (microtime(true) * 1000) - $startedAt,
                    'errorName' => $details['errorName'],
                    'errorMessage' => $details['errorMessage'],
                    'stackTrace' => $details['stackTrace'],
                    'stackFrames' => $details['stackFrames'],
                    'sourceIp' => $request->ip(),
                    'userAgent' => $request->userAgent(),
                ]);
                throw $exc;
            }

            $executionTimeMs = (int) (microtime(true) * 1000) - $startedAt;
            $statusCode = $response->getStatusCode();
            $status = $statusCode >= 500 ? 'failed' : ($statusCode >= 400 ? 'warning' : 'success');

            $response->headers->set('x-trace-id', $traceId);

            $responseBody = null;
            try {
                $content = $response->getContent();
                if (is_string($content) && $content !== '') {
                    $trim = ltrim($content);
                    if ($trim !== '' && ($trim[0] === '{' || $trim[0] === '[')) {
                        $decoded = json_decode($content, true);
                        $responseBody = is_array($decoded) ? $decoded : substr($content, 0, 5000);
                    } else {
                        $responseBody = substr($content, 0, 5000);
                    }
                }
            } catch (\Throwable) {
                $responseBody = null;
            }

            $this->client->addBreadcrumb('HTTP request finished', category: 'http', level: $status === 'failed' ? 'error' : ($status === 'warning' ? 'warning' : 'info'), metadata: [
                'statusCode' => $statusCode,
                'executionTimeMs' => $executionTimeMs,
            ]);

            $this->client->captureEvent([
                'eventType' => 'api',
                'method' => $request->getMethod(),
                'endpoint' => $path,
                'requestUrl' => $requestUrl,
                'traceId' => $traceId,
                'requestHeaders' => $request->headers->all(),
                'requestPayload' => $requestPayload,
                'responseHeaders' => $response->headers->all(),
                'responsePayload' => $responseBody,
                'status' => $status,
                'statusCode' => $statusCode,
                'executionTimeMs' => $executionTimeMs,
                'sourceIp' => $request->ip(),
                'userAgent' => $request->userAgent(),
            ]);

            return $response;
        });
    }
}
