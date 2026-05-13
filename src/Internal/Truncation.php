<?php

declare(strict_types=1);

namespace ReplayStack\Sdk\Internal;

final class Truncation
{
    /**
     * Return `$value` unchanged when its JSON encoding fits in `$maxBytes`,
     * otherwise the TS-aligned truncation marker.
     */
    public static function truncatePayload(mixed $value, int $maxBytes): mixed
    {
        if ($value === null || $maxBytes <= 0) {
            return $value;
        }
        $encoded = self::safeJsonEncode($value);
        if ($encoded === null) {
            return $value;
        }
        $size = strlen($encoded);
        if ($size <= $maxBytes) {
            return $value;
        }
        $previewLen = min($maxBytes, 2000);
        return [
            '__truncated' => true,
            'originalSizeBytes' => $size,
            'maxSizeBytes' => $maxBytes,
            'preview' => substr($encoded, 0, $previewLen),
        ];
    }

    /**
     * JSON-safe deep clone; arrays/objects with circular refs become `[Circular]`.
     */
    public static function safeJsonClone(mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }
        $encoded = self::safeJsonEncode($value);
        if ($encoded === null) {
            return is_scalar($value) ? $value : (string) json_encode((string) $value);
        }
        return json_decode($encoded, true);
    }

    public static function safeJsonEncode(mixed $value): ?string
    {
        try {
            $encoded = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION);
            return $encoded === false ? null : $encoded;
        } catch (\Throwable) {
            return null;
        }
    }
}
