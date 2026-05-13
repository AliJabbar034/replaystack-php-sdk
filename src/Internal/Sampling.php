<?php

declare(strict_types=1);

namespace ReplayStack\Sdk\Internal;

final class Sampling
{
    /**
     * Probabilistic sampling. Returns true when an event should be captured.
     */
    public static function shouldSample(float $rate = 1.0): bool
    {
        if ($rate >= 1.0) {
            return true;
        }
        if ($rate <= 0.0) {
            return false;
        }
        return mt_rand() / mt_getrandmax() <= $rate;
    }

    /**
     * Returns true when `$path` matches an entry in `$ignoredPaths`.
     * Supports `prefix*` glob suffix as well as plain prefix matching.
     *
     * @param array<int, string>|null $ignoredPaths
     */
    public static function shouldIgnorePath(?string $path, ?array $ignoredPaths = null): bool
    {
        if ($path === null || $path === '' || $ignoredPaths === null) {
            return false;
        }
        foreach ($ignoredPaths as $entry) {
            if ($entry === '') {
                continue;
            }
            if (str_ends_with($entry, '*')) {
                if (str_starts_with($path, substr($entry, 0, -1))) {
                    return true;
                }
                continue;
            }
            if ($path === $entry || str_starts_with($path, $entry)) {
                return true;
            }
        }
        return false;
    }
}
