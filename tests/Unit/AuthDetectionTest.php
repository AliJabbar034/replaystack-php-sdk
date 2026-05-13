<?php

declare(strict_types=1);

namespace ReplayStack\Sdk\Tests\Unit;

use PHPUnit\Framework\TestCase;
use ReplayStack\Sdk\Enums\AuthMode;
use ReplayStack\Sdk\Internal\AuthDetection;

final class AuthDetectionTest extends TestCase
{
    public function testNoHeadersIsNone(): void
    {
        self::assertSame(AuthMode::None, AuthDetection::detect([])['mode']);
        self::assertSame(AuthMode::None, AuthDetection::detect(null)['mode']);
    }

    public function testBearer(): void
    {
        $result = AuthDetection::detect(['Authorization' => 'Bearer abc.def.ghi']);
        self::assertSame(AuthMode::Bearer, $result['mode']);
        self::assertSame('Bearer', $result['scheme']);
    }

    public function testBasic(): void
    {
        $result = AuthDetection::detect(['authorization' => 'Basic Zm9vOmJhcg==']);
        self::assertSame(AuthMode::Basic, $result['mode']);
        self::assertSame('Basic', $result['scheme']);
    }

    public function testTokenAuthIsApiKey(): void
    {
        $result = AuthDetection::detect(['Authorization' => 'Token abc']);
        self::assertSame(AuthMode::ApiKey, $result['mode']);
    }

    public function testApiKeyHeaderDetected(): void
    {
        $result = AuthDetection::detect(['X-API-Key' => 'k']);
        self::assertSame(AuthMode::ApiKey, $result['mode']);
        self::assertSame('x-api-key', $result['scheme']);
    }

    public function testCookieFallback(): void
    {
        $result = AuthDetection::detect(['Cookie' => 'session=1']);
        self::assertSame(AuthMode::Cookie, $result['mode']);
    }

    public function testArrayValuedHeaderIsHandled(): void
    {
        $result = AuthDetection::detect(['authorization' => ['Bearer abc']]);
        self::assertSame(AuthMode::Bearer, $result['mode']);
    }
}
