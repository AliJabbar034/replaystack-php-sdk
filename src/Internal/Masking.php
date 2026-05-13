<?php

declare(strict_types=1);

namespace ReplayStack\Sdk\Internal;

final class Masking
{
    public const DEFAULTS = [
        'authorization',
        'password',
        'passwd',
        'pwd',
        'token',
        'access_token',
        'refresh_token',
        'apikey',
        'api_key',
        'secret',
        'client_secret',
        'cookie',
        'set-cookie',
        'cardnumber',
        'card_number',
        'cvv',
        'otp',
    ];

    private const MASKED = '[MASKED]';
    private const CIRCULAR = '[Circular]';

    /**
     * Deep-clone `$value` and replace sensitive field values by `[MASKED]`.
     * Field detection is case-insensitive and normalises `-`, `_`, spaces.
     *
     * @param array<int, string>|null $customFields
     */
    public static function mask(mixed $value, ?array $customFields = null): mixed
    {
        $fields = self::DEFAULTS;
        if ($customFields !== null) {
            foreach ($customFields as $field) {
                $fields[] = self::normalizeKey($field);
            }
        }
        $fieldsSet = array_flip(array_map(self::normalizeKey(...), $fields));

        $seen = new \SplObjectStorage();
        return self::deepMask($value, $fieldsSet, $seen);
    }

    public static function normalizeKey(string $key): string
    {
        return strtolower(str_replace([' ', '-'], '_', $key));
    }

    /**
     * @param array<string, int> $fieldsSet
     */
    private static function deepMask(mixed $value, array $fieldsSet, \SplObjectStorage $seen): mixed
    {
        if ($value === null || is_scalar($value)) {
            return $value;
        }
        if ($value instanceof \JsonSerializable) {
            return self::deepMask($value->jsonSerialize(), $fieldsSet, $seen);
        }
        if (is_object($value)) {
            if ($seen->contains($value)) {
                return self::CIRCULAR;
            }
            $seen->attach($value);
            $value = get_object_vars($value);
        }
        if (is_array($value)) {
            $out = [];
            foreach ($value as $key => $item) {
                if (is_string($key) && isset($fieldsSet[self::normalizeKey($key)])) {
                    $out[$key] = self::MASKED;
                    continue;
                }
                $out[$key] = self::deepMask($item, $fieldsSet, $seen);
            }
            return $out;
        }
        return $value;
    }
}
