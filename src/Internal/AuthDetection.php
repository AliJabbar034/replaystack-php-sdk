<?php

declare(strict_types=1);

namespace ReplayStack\Sdk\Internal;

use ReplayStack\Sdk\Enums\AuthMode;

final class AuthDetection
{
    private const API_KEY_HEADERS = [
        'x-api-key',
        'x-apikey',
        'x-auth-token',
        'x-access-token',
        'x-token',
        'apikey',
        'api-key',
        'authentication',
    ];

    /**
     * Inspect request headers and return the detected auth signal.
     * Must be called BEFORE masking — no raw token value is ever returned.
     *
     * @param array<string, mixed>|null $headers
     * @return array{mode: AuthMode, scheme: ?string}
     */
    public static function detect(?array $headers): array
    {
        if ($headers === null || $headers === []) {
            return ['mode' => AuthMode::None, 'scheme' => null];
        }

        $flat = self::flatten($headers);

        $authz = $flat['authorization'] ?? null;
        if (is_string($authz) && $authz !== '') {
            $scheme = '';
            if (preg_match('/^\s*(\S+)/', $authz, $m) === 1) {
                $scheme = $m[1];
            }
            $schemeLower = strtolower($scheme);
            return match (true) {
                $schemeLower === 'bearer' => ['mode' => AuthMode::Bearer, 'scheme' => $scheme],
                $schemeLower === 'basic' => ['mode' => AuthMode::Basic, 'scheme' => $scheme],
                in_array($schemeLower, ['token', 'apikey', 'api-key'], true) => ['mode' => AuthMode::ApiKey, 'scheme' => $scheme],
                default => ['mode' => AuthMode::Other, 'scheme' => $scheme !== '' ? $scheme : null],
            };
        }

        foreach (self::API_KEY_HEADERS as $candidate) {
            if (!empty($flat[$candidate])) {
                return ['mode' => AuthMode::ApiKey, 'scheme' => $candidate];
            }
        }

        if (!empty($flat['cookie'])) {
            return ['mode' => AuthMode::Cookie, 'scheme' => null];
        }

        return ['mode' => AuthMode::None, 'scheme' => null];
    }

    /**
     * @param array<string, mixed> $headers
     * @return array<string, string>
     */
    private static function flatten(array $headers): array
    {
        $out = [];
        foreach ($headers as $key => $value) {
            if ($value === null) {
                continue;
            }
            if (is_array($value)) {
                $value = implode(', ', array_map(static fn ($v): string => is_scalar($v) ? (string) $v : '', $value));
            }
            $out[strtolower((string) $key)] = (string) $value;
        }
        return $out;
    }
}
