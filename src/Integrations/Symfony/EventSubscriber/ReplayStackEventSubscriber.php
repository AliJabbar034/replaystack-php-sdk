<?php

declare(strict_types=1);

namespace ReplayStack\Sdk\Integrations\Symfony\EventSubscriber;

use ReplayStack\Sdk\Context\BreadcrumbScope;
use ReplayStack\Sdk\Internal\ErrorDetails;
use ReplayStack\Sdk\Internal\UrlHelpers;
use ReplayStack\Sdk\ReplayStack;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Symfony HttpKernel subscriber that mirrors the Laravel middleware behavior:
 * pushes a per-request breadcrumb scope, captures the API event on response /
 * exception, and propagates `x-trace-id` end to end.
 */
final class ReplayStackEventSubscriber implements EventSubscriberInterface
{
    private const DEFAULT_IGNORED_PATHS = ['/health', '/metrics', '/favicon.ico'];

    /** @var array<string, array{startedAtMs: int, traceId: string, path: ?string, requestUrl: ?string, requestPayload: mixed, requestHeaders: array<string, mixed>, sourceIp: ?string, userAgent: ?string, throwable: ?\Throwable, scoped: bool}> */
    private array $contexts = [];

    /**
     * @param array<int, string> $ignoredPaths
     */
    public function __construct(
        private readonly ReplayStack $client,
        private readonly array $ignoredPaths = [],
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onRequest', 4096],
            KernelEvents::EXCEPTION => ['onException', 4096],
            KernelEvents::RESPONSE => ['onResponse', -4096],
            KernelEvents::TERMINATE => ['onTerminate', -4096],
        ];
    }

    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $request = $event->getRequest();
        $path = UrlHelpers::normalizeEndpoint('/' . ltrim($request->getPathInfo(), '/'));

        $ignored = array_merge(self::DEFAULT_IGNORED_PATHS, $this->ignoredPaths);
        foreach ($ignored as $entry) {
            if ($entry === '') {
                continue;
            }
            $needle = str_ends_with($entry, '*') ? substr($entry, 0, -1) : $entry;
            if ($path === $entry || str_starts_with((string) $path, $needle)) {
                return;
            }
        }

        BreadcrumbScope::push();

        $traceId = $request->headers->get('x-trace-id') ?: UrlHelpers::createTraceId();
        $request->attributes->set('_replaystack_trace_id', $traceId);

        $this->client->addBreadcrumb('HTTP request started', category: 'http', metadata: [
            'method' => $request->getMethod(),
            'endpoint' => $path,
        ]);

        $payload = null;
        try {
            $content = $request->getContent();
            if (is_string($content) && $content !== '') {
                $trim = ltrim($content);
                if ($trim !== '' && ($trim[0] === '{' || $trim[0] === '[')) {
                    $decoded = json_decode($content, true);
                    $payload = is_array($decoded) ? $decoded : substr($content, 0, 5000);
                } else {
                    $payload = substr($content, 0, 5000);
                }
            }
        } catch (\Throwable) {
            $payload = null;
        }

        $this->contexts[spl_object_hash($request)] = [
            'startedAtMs' => (int) (microtime(true) * 1000),
            'traceId' => $traceId,
            'path' => $path,
            'requestUrl' => $request->getSchemeAndHttpHost() . $request->getRequestUri(),
            'requestPayload' => $payload,
            'requestHeaders' => $request->headers->all(),
            'sourceIp' => $request->getClientIp(),
            'userAgent' => $request->headers->get('user-agent'),
            'throwable' => null,
            'scoped' => true,
        ];
    }

    public function onException(ExceptionEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $key = spl_object_hash($event->getRequest());
        if (!isset($this->contexts[$key])) {
            return;
        }
        $this->contexts[$key]['throwable'] = $event->getThrowable();
    }

    public function onResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $key = spl_object_hash($event->getRequest());
        if (!isset($this->contexts[$key])) {
            return;
        }
        $traceId = $this->contexts[$key]['traceId'];
        $event->getResponse()->headers->set('x-trace-id', $traceId);
    }

    public function onTerminate(TerminateEvent $event): void
    {
        $key = spl_object_hash($event->getRequest());
        if (!isset($this->contexts[$key])) {
            return;
        }
        $ctx = $this->contexts[$key];
        unset($this->contexts[$key]);

        $request = $event->getRequest();
        $response = $event->getResponse();
        $statusCode = $response->getStatusCode();
        $status = $statusCode >= 500 ? 'failed' : ($statusCode >= 400 ? 'warning' : 'success');
        $executionTimeMs = (int) (microtime(true) * 1000) - $ctx['startedAtMs'];

        $responsePayload = null;
        try {
            $content = $response->getContent();
            if (is_string($content) && $content !== '') {
                $trim = ltrim($content);
                if ($trim !== '' && ($trim[0] === '{' || $trim[0] === '[')) {
                    $decoded = json_decode($content, true);
                    $responsePayload = is_array($decoded) ? $decoded : substr($content, 0, 5000);
                } else {
                    $responsePayload = substr($content, 0, 5000);
                }
            }
        } catch (\Throwable) {
            $responsePayload = null;
        }

        $base = [
            'eventType' => 'api',
            'method' => $request->getMethod(),
            'endpoint' => $ctx['path'],
            'requestUrl' => $ctx['requestUrl'],
            'traceId' => $ctx['traceId'],
            'requestHeaders' => $ctx['requestHeaders'],
            'requestPayload' => $ctx['requestPayload'],
            'responseHeaders' => $response->headers->all(),
            'responsePayload' => $responsePayload,
            'statusCode' => $statusCode,
            'executionTimeMs' => $executionTimeMs,
            'sourceIp' => $ctx['sourceIp'],
            'userAgent' => $ctx['userAgent'],
            'status' => $status,
        ];

        if ($ctx['throwable'] instanceof \Throwable) {
            $details = ErrorDetails::fromError($ctx['throwable']);
            $this->client->addBreadcrumb('Unhandled exception captured', category: 'exception', level: 'error', metadata: [
                'errorName' => $details['errorName'],
                'errorMessage' => $details['errorMessage'],
            ]);
            $base['status'] = 'failed';
            $base['errorName'] = $details['errorName'];
            $base['errorMessage'] = $details['errorMessage'];
            $base['stackTrace'] = $details['stackTrace'];
            $base['stackFrames'] = $details['stackFrames'];
        } else {
            $this->client->addBreadcrumb('HTTP request finished', category: 'http', level: $status === 'failed' ? 'error' : ($status === 'warning' ? 'warning' : 'info'), metadata: [
                'statusCode' => $statusCode,
                'executionTimeMs' => $executionTimeMs,
            ]);
        }

        try {
            $this->client->captureEvent($base);
        } finally {
            if ($ctx['scoped']) {
                BreadcrumbScope::pop();
            }
        }
    }
}
