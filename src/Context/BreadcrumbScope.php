<?php

declare(strict_types=1);

namespace ReplayStack\Sdk\Context;

use ReplayStack\Sdk\Breadcrumb;

/**
 * Per-request breadcrumb scope. PHP requests are single-threaded so a static
 * stack is enough — push a scope at the start of a request, pop it at the end.
 *
 * Mirrors the Python SDK's `run_with_replaystack_context` semantics.
 */
final class BreadcrumbScope
{
    /** @var array<int, array<int, Breadcrumb>> */
    private static array $stack = [];

    public static function push(): void
    {
        self::$stack[] = [];
    }

    public static function pop(): void
    {
        array_pop(self::$stack);
    }

    public static function isActive(): bool
    {
        return self::$stack !== [];
    }

    /**
     * Push a breadcrumb onto the active scope; returns false when no scope is active.
     */
    public static function add(Breadcrumb $breadcrumb, int $maxBreadcrumbs): bool
    {
        $top = self::topRef();
        if ($top === null) {
            return false;
        }
        $top[] = $breadcrumb;
        if ($maxBreadcrumbs > 0 && count($top) > $maxBreadcrumbs) {
            $top = array_slice($top, -1 * $maxBreadcrumbs);
        }
        self::$stack[array_key_last(self::$stack)] = $top;
        return true;
    }

    /**
     * @return array<int, array<string, mixed>>|null
     */
    public static function get(): ?array
    {
        $top = self::topRef();
        if ($top === null) {
            return null;
        }
        return array_map(static fn (Breadcrumb $b): array => $b->toArray(), $top);
    }

    public static function clear(): bool
    {
        if (self::$stack === []) {
            return false;
        }
        self::$stack[array_key_last(self::$stack)] = [];
        return true;
    }

    /**
     * Execute `$callback` inside a fresh breadcrumb scope and pop the scope on return.
     *
     * @template T
     * @param  callable(): T $callback
     * @return T
     */
    public static function run(callable $callback): mixed
    {
        self::push();
        try {
            return $callback();
        } finally {
            self::pop();
        }
    }

    /**
     * @return array<int, Breadcrumb>|null
     */
    private static function topRef(): ?array
    {
        if (self::$stack === []) {
            return null;
        }
        return self::$stack[array_key_last(self::$stack)];
    }
}
