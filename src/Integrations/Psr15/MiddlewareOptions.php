<?php

declare(strict_types=1);

namespace ReplayStack\Sdk\Integrations\Psr15;

use Psr\Http\Message\ServerRequestInterface;

final class MiddlewareOptions
{
    /**
     * @param array<int, string>|null $ignoredPaths
     * @param (callable(ServerRequestInterface): ?string)|null $getTraceId
     * @param (callable(array{method: string, path: ?string, statusCode: int, executionTimeMs: int}): bool)|null $shouldCapture
     */
    public function __construct(
        public readonly bool $captureRequestBody = true,
        public readonly bool $captureResponseBody = true,
        public readonly bool $captureHeaders = true,
        public readonly ?array $ignoredPaths = null,
        public readonly mixed $getTraceId = null,
        public readonly mixed $shouldCapture = null,
    ) {
    }
}
