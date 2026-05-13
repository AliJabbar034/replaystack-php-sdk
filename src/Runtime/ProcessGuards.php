<?php

declare(strict_types=1);

namespace ReplayStack\Sdk\Runtime;

use ReplayStack\Sdk\ReplayStack;

/**
 * Wire interpreter-level hooks so uncaught exceptions / fatal errors are
 * captured and the offline queue is drained on shutdown.
 *
 * PHP analog of TS `installReplayStackProcessGuards` and Python
 * `install_replaystack_process_guards`.
 */
final class ProcessGuards
{
    /**
     * @return callable(): void Unsubscribe callable that restores previous handlers.
     */
    public static function install(
        ReplayStack $client,
        bool $uncaughtException = true,
        bool $fatalErrors = true,
        bool $flushOnShutdown = true,
    ): callable {
        $unsubs = [];

        if ($uncaughtException) {
            $previous = set_exception_handler(static function (\Throwable $exception) use ($client): void {
                try {
                    $client->captureException($exception, [
                        'eventType' => 'custom',
                        'endpoint' => '/runtime/uncaughtException',
                        'statusCode' => 500,
                    ]);
                } catch (\Throwable) {
                    // never propagate
                }
                throw $exception;
            });
            $unsubs[] = static function () use ($previous): void {
                set_exception_handler($previous);
            };
        }

        if ($fatalErrors) {
            register_shutdown_function(static function () use ($client): void {
                $err = error_get_last();
                if ($err === null) {
                    return;
                }
                $type = (int) $err['type'];
                if (!in_array($type, [\E_ERROR, \E_PARSE, \E_CORE_ERROR, \E_COMPILE_ERROR, \E_USER_ERROR], true)) {
                    return;
                }
                try {
                    $client->captureEvent([
                        'eventType' => 'custom',
                        'endpoint' => '/runtime/fatalError',
                        'status' => 'failed',
                        'statusCode' => 500,
                        'errorName' => self::errorTypeName($type),
                        'errorMessage' => (string) ($err['message'] ?? 'fatal error'),
                        'stackFrames' => [[
                            'fileName' => (string) ($err['file'] ?? ''),
                            'lineNumber' => (int) ($err['line'] ?? 0),
                            'raw' => sprintf('%s:%d', $err['file'] ?? '', $err['line'] ?? 0),
                        ]],
                    ]);
                } catch (\Throwable) {
                    // never propagate
                }
            });
            // No reliable way to unregister a specific shutdown function before 8.4 —
            // the unsubscribe callable below documents it as a no-op for fatal_errors.
            $unsubs[] = static function (): void {};
        }

        if ($flushOnShutdown) {
            register_shutdown_function(static function () use ($client): void {
                try {
                    if (function_exists('fastcgi_finish_request')) {
                        @fastcgi_finish_request();
                    }
                    $client->flush(2.0);
                } catch (\Throwable) {
                    // never propagate
                }
            });
            $unsubs[] = static function (): void {};
        }

        return static function () use ($unsubs): void {
            foreach ($unsubs as $fn) {
                try {
                    $fn();
                } catch (\Throwable) {
                    // never propagate
                }
            }
        };
    }

    private static function errorTypeName(int $type): string
    {
        return match ($type) {
            \E_ERROR => 'E_ERROR',
            \E_PARSE => 'E_PARSE',
            \E_CORE_ERROR => 'E_CORE_ERROR',
            \E_COMPILE_ERROR => 'E_COMPILE_ERROR',
            \E_USER_ERROR => 'E_USER_ERROR',
            default => sprintf('E_UNKNOWN(%d)', $type),
        };
    }
}
