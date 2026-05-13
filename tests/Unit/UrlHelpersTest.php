<?php

declare(strict_types=1);

namespace ReplayStack\Sdk\Tests\Unit;

use PHPUnit\Framework\TestCase;
use ReplayStack\Sdk\Internal\UrlHelpers;

final class UrlHelpersTest extends TestCase
{
    public function testCreateTraceIdLooksLikeUuid(): void
    {
        $id = UrlHelpers::createTraceId();
        self::assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/',
            $id,
        );
    }

    public function testNormalizeEndpointStripsQueryAndHost(): void
    {
        self::assertSame('/items/1', UrlHelpers::normalizeEndpoint('/items/1?foo=bar'));
        self::assertSame('/items/1', UrlHelpers::normalizeEndpoint('https://api.example.com/items/1?foo=bar'));
        self::assertNull(UrlHelpers::normalizeEndpoint(null));
        self::assertSame('', UrlHelpers::normalizeEndpoint(''));
    }

    public function testNormalizeAbsoluteRequestUrl(): void
    {
        self::assertSame(
            'https://example.com/path?q=1',
            UrlHelpers::normalizeAbsoluteRequestUrl('https://example.com/path?q=1'),
        );
        self::assertNull(UrlHelpers::normalizeAbsoluteRequestUrl('/relative/path'));
        self::assertNull(UrlHelpers::normalizeAbsoluteRequestUrl(null));
    }

    public function testBuildAbsoluteRequestUrlFromParts(): void
    {
        $built = UrlHelpers::buildAbsoluteRequestUrlFromParts(
            '/items/1?x=1',
            fn (string $name): ?string => match ($name) {
                'host' => 'api.example.com',
                'x-forwarded-proto' => 'https',
                default => null,
            },
        );
        self::assertSame('https://api.example.com/items/1?x=1', $built);
    }

    public function testBuildAbsoluteRequestUrlPassesThroughAbsolute(): void
    {
        $built = UrlHelpers::buildAbsoluteRequestUrlFromParts(
            'http://foo/bar',
            fn (string $name): ?string => null,
        );
        self::assertSame('http://foo/bar', $built);
    }

    public function testTruncateUtf8String(): void
    {
        self::assertSame('hello', UrlHelpers::truncateUtf8String('hello', 100));
        self::assertSame('hel…', UrlHelpers::truncateUtf8String('hello world', 3));
    }
}
