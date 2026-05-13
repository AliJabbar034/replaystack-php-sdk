<?php

declare(strict_types=1);

namespace ReplayStack\Sdk\Tests\Unit;

use PHPUnit\Framework\TestCase;
use ReplayStack\Sdk\Internal\Truncation;

final class TruncationTest extends TestCase
{
    public function testReturnsAsIsWhenSmall(): void
    {
        self::assertSame(['a' => 1], Truncation::truncatePayload(['a' => 1], 1024));
    }

    public function testReturnsTruncatedMarker(): void
    {
        $big = str_repeat('a', 2048);
        $out = Truncation::truncatePayload(['b' => $big], 256);
        self::assertIsArray($out);
        self::assertTrue($out['__truncated']);
        self::assertSame(256, $out['maxSizeBytes']);
        self::assertGreaterThan(256, $out['originalSizeBytes']);
        self::assertIsString($out['preview']);
    }

    public function testSafeJsonClone(): void
    {
        self::assertSame(['x' => 1], Truncation::safeJsonClone(['x' => 1]));
        self::assertSame('hi', Truncation::safeJsonClone('hi'));
    }
}
