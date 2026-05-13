<?php

declare(strict_types=1);

namespace ReplayStack\Sdk\Tests\Unit;

use PHPUnit\Framework\TestCase;
use ReplayStack\Sdk\Internal\Sampling;

final class SamplingTest extends TestCase
{
    public function testRateOneAlwaysTrue(): void
    {
        for ($i = 0; $i < 50; $i++) {
            self::assertTrue(Sampling::shouldSample(1.0));
        }
    }

    public function testRateZeroAlwaysFalse(): void
    {
        for ($i = 0; $i < 50; $i++) {
            self::assertFalse(Sampling::shouldSample(0.0));
        }
    }

    public function testIgnoredPathExact(): void
    {
        self::assertTrue(Sampling::shouldIgnorePath('/health', ['/health']));
        self::assertFalse(Sampling::shouldIgnorePath('/users', ['/health']));
    }

    public function testIgnoredPathPrefix(): void
    {
        self::assertTrue(Sampling::shouldIgnorePath('/internal/metrics', ['/internal']));
        self::assertTrue(Sampling::shouldIgnorePath('/internal/metrics', ['/internal*']));
        self::assertFalse(Sampling::shouldIgnorePath('/public', ['/internal*']));
    }

    public function testNullsAreSafe(): void
    {
        self::assertFalse(Sampling::shouldIgnorePath(null, ['/x']));
        self::assertFalse(Sampling::shouldIgnorePath('/x', null));
    }
}
