<?php

declare(strict_types=1);

namespace ReplayStack\Sdk\Internal;

use ReplayStack\Sdk\StackFrame;

final class StackTraceParser
{
    /**
     * Walk a live exception's PHP trace into structured frames.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function parseException(\Throwable $error): array
    {
        $frames = [];

        $frames[] = (new StackFrame(
            functionName: null,
            fileName: $error->getFile(),
            lineNumber: $error->getLine(),
            raw: sprintf('%s:%d', $error->getFile(), $error->getLine()),
        ))->toArray();

        foreach ($error->getTrace() as $frame) {
            $function = $frame['function'] ?? null;
            if (isset($frame['class'])) {
                $function = $frame['class'] . ($frame['type'] ?? '::') . $function;
            }
            $file = $frame['file'] ?? null;
            $line = $frame['line'] ?? null;
            $frames[] = (new StackFrame(
                functionName: is_string($function) ? $function : null,
                fileName: is_string($file) ? $file : null,
                lineNumber: is_int($line) ? $line : null,
                raw: trim(($file ?? '[internal]') . ($line !== null ? ":{$line}" : '') . ' in ' . ($function ?? '')),
            ))->toArray();
        }

        return $frames;
    }

    /**
     * Fallback parser for pre-formatted stack strings (Python File-line format
     * and V8/Node `at fn (file:L:C)` format).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function parseString(?string $stack): array
    {
        if ($stack === null || $stack === '') {
            return [];
        }
        $parsed = [];
        foreach (preg_split('/\r?\n/', $stack) as $line) {
            $line = trim((string) $line);
            if ($line === '') {
                continue;
            }
            $frame = self::parsePythonFrame($line) ?? self::parseV8Frame($line);
            $parsed[] = $frame ?? ['raw' => $line];
        }
        return $parsed;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function parsePythonFrame(string $line): ?array
    {
        if (!str_starts_with($line, 'File "')) {
            return null;
        }
        if (preg_match('/^File\s+"([^"]+)",\s+line\s+(\d+)(?:,\s+in\s+(.+))?$/', $line, $m) !== 1) {
            return ['raw' => $line];
        }
        return [
            'functionName' => $m[3] ?? null,
            'fileName' => $m[1],
            'lineNumber' => (int) $m[2],
            'raw' => $line,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function parseV8Frame(string $line): ?array
    {
        if (!str_starts_with($line, 'at ')) {
            return null;
        }
        $body = substr($line, 3);
        if (str_starts_with($body, 'async ')) {
            $body = substr($body, 6);
        }

        if (str_ends_with($body, ')') && str_contains($body, '(')) {
            $openParen = strrpos($body, ' (');
            if ($openParen !== false) {
                $name = substr($body, 0, $openParen);
                $location = substr($body, $openParen + 2, -1);
                [$file, $lineNo, $colNo] = self::splitLocation($location);
                if ($lineNo !== null) {
                    return [
                        'functionName' => trim($name) !== '' ? $name : null,
                        'fileName' => $file,
                        'lineNumber' => $lineNo,
                        'columnNumber' => $colNo,
                        'raw' => $line,
                    ];
                }
            }
        }

        [$file, $lineNo, $colNo] = self::splitLocation($body);
        if ($lineNo !== null) {
            return [
                'fileName' => $file,
                'lineNumber' => $lineNo,
                'columnNumber' => $colNo,
                'raw' => $line,
            ];
        }

        return ['raw' => $line];
    }

    /**
     * @return array{0: string|null, 1: int|null, 2: int|null}
     */
    private static function splitLocation(string $value): array
    {
        $parts = explode(':', $value);
        if (count($parts) < 3) {
            return [null, null, null];
        }
        $colStr = array_pop($parts);
        $lineStr = array_pop($parts);
        $file = implode(':', $parts);
        if (!ctype_digit($lineStr) || !ctype_digit($colStr)) {
            return [null, null, null];
        }
        return [$file, (int) $lineStr, (int) $colStr];
    }
}
