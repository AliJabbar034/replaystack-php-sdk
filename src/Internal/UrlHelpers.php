<?php

declare(strict_types=1);

namespace ReplayStack\Sdk\Internal;

final class UrlHelpers
{
    public static function createTraceId(): string
    {
        $data = random_bytes(16);
        // RFC 4122 v4 layout.
        $data[6] = chr((ord($data[6]) & 0x0F) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3F) | 0x80);
        $hex = bin2hex($data);
        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12),
        );
    }

    /**
     * Strip query, normalize a path-or-absolute-URL to just its path.
     */
    public static function normalizeEndpoint(?string $endpoint): ?string
    {
        if ($endpoint === null || $endpoint === '') {
            return $endpoint;
        }
        $parts = parse_url($endpoint);
        if (is_array($parts) && isset($parts['scheme'], $parts['host'])) {
            return $parts['path'] ?? '/';
        }
        $pos = strpos($endpoint, '?');
        return $pos === false ? $endpoint : substr($endpoint, 0, $pos);
    }

    /**
     * Return canonical absolute http(s) URL or null when not absolute.
     */
    public static function normalizeAbsoluteRequestUrl(?string $candidate): ?string
    {
        if ($candidate === null || $candidate === '') {
            return null;
        }
        if (preg_match('/^https?:\/\//i', $candidate) !== 1) {
            return null;
        }
        $parts = parse_url($candidate);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }
        $rebuilt = "{$parts['scheme']}://{$parts['host']}";
        if (isset($parts['port'])) {
            $rebuilt .= ':' . $parts['port'];
        }
        $rebuilt .= $parts['path'] ?? '';
        if (isset($parts['query'])) {
            $rebuilt .= '?' . $parts['query'];
        }
        if (isset($parts['fragment'])) {
            $rebuilt .= '#' . $parts['fragment'];
        }
        return $rebuilt;
    }

    /**
     * Build `scheme://host/path?query` from path+query plus forwarded/Host headers.
     *
     * @param callable(string): (string|null) $getHeader
     */
    public static function buildAbsoluteRequestUrlFromParts(
        string $pathWithQuery,
        callable $getHeader,
        ?string $protocolFallback = null,
    ): ?string {
        if (preg_match('/^https?:\/\//i', $pathWithQuery) === 1) {
            return self::normalizeAbsoluteRequestUrl($pathWithQuery) ?? $pathWithQuery;
        }

        $forwardedHost = self::firstValue($getHeader('x-forwarded-host'));
        $host = $forwardedHost !== '' ? $forwardedHost : self::firstValue($getHeader('host'));
        if ($host === '') {
            return null;
        }

        $forwardedProto = self::firstValue($getHeader('x-forwarded-proto'));
        $proto = rtrim(
            $forwardedProto !== '' ? $forwardedProto : ($protocolFallback ?? 'http'),
            ':',
        );
        $path = str_starts_with($pathWithQuery, '/') ? $pathWithQuery : "/{$pathWithQuery}";
        return "{$proto}://{$host}{$path}";
    }

    /**
     * Trim a UTF-8 string to fit within `$maxBytes` bytes, suffixing with `…`.
     */
    public static function truncateUtf8String(string $value, int $maxBytes): string
    {
        if ($value === '' || $maxBytes <= 0) {
            return $value;
        }
        if (strlen($value) <= $maxBytes) {
            return $value;
        }
        $end = $maxBytes;
        while ($end > 0) {
            $slice = mb_strcut($value, 0, $end, 'UTF-8');
            if (strlen($slice) <= $maxBytes) {
                return $slice . '…';
            }
            --$end;
        }
        return '…';
    }

    private static function firstValue(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_array($value)) {
            $value = $value[0] ?? '';
        }
        $str = is_scalar($value) ? (string) $value : '';
        $pos = strpos($str, ',');
        return trim($pos === false ? $str : substr($str, 0, $pos));
    }
}
