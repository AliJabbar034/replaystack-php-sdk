<?php

declare(strict_types=1);

namespace ReplayStack\Sdk\Internal;

final class ErrorDetails
{
    /**
     * Build `errorName`, `errorMessage`, `stackTrace`, `stackFrames` from any error-like.
     *
     * @return array{errorName: ?string, errorMessage: ?string, stackTrace: ?string, stackFrames: array<int, array<string, mixed>>}
     */
    public static function fromError(mixed $error): array
    {
        if ($error instanceof \Throwable) {
            return [
                'errorName' => $error::class,
                'errorMessage' => $error->getMessage(),
                'stackTrace' => (string) $error,
                'stackFrames' => StackTraceParser::parseException($error),
            ];
        }
        if (is_string($error)) {
            return [
                'errorName' => null,
                'errorMessage' => $error,
                'stackTrace' => null,
                'stackFrames' => [],
            ];
        }
        return [
            'errorName' => null,
            'errorMessage' => Truncation::safeJsonEncode($error) ?? (string) $error,
            'stackTrace' => null,
            'stackFrames' => [],
        ];
    }
}
