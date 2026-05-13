<?php

declare(strict_types=1);

namespace ReplayStack\Sdk\Tests\Unit;

use PHPUnit\Framework\TestCase;
use ReplayStack\Sdk\Internal\Masking;

final class MaskingTest extends TestCase
{
    public function testMasksKnownFields(): void
    {
        $masked = Masking::mask([
            'name' => 'jane',
            'password' => 'hunter2',
            'token' => 'abc',
            'profile' => ['secret' => 'shhh', 'public' => 'ok'],
            'authorization' => 'Bearer xxx',
            'set-cookie' => 'session=abc',
        ]);

        self::assertSame('jane', $masked['name']);
        self::assertSame('[MASKED]', $masked['password']);
        self::assertSame('[MASKED]', $masked['token']);
        self::assertSame('[MASKED]', $masked['profile']['secret']);
        self::assertSame('ok', $masked['profile']['public']);
        self::assertSame('[MASKED]', $masked['authorization']);
        self::assertSame('[MASKED]', $masked['set-cookie']);
    }

    public function testCustomFieldsAreCaseInsensitiveAndNormalized(): void
    {
        $masked = Masking::mask(['phone_number' => '555', 'Phone-Number' => '555'], ['phone-number']);
        self::assertSame('[MASKED]', $masked['phone_number']);
        self::assertSame('[MASKED]', $masked['Phone-Number']);
    }

    public function testCircularReferencesAreReplaced(): void
    {
        $node = new \stdClass();
        $node->password = 'x';
        $node->self = $node;
        $masked = Masking::mask($node);
        self::assertSame('[MASKED]', $masked['password']);
        self::assertSame('[Circular]', $masked['self']);
    }

    public function testJsonSerializableIsUnwrapped(): void
    {
        $payload = new class implements \JsonSerializable {
            public function jsonSerialize(): array
            {
                return ['password' => 'p', 'k' => 'v'];
            }
        };
        $masked = Masking::mask($payload);
        self::assertSame('[MASKED]', $masked['password']);
        self::assertSame('v', $masked['k']);
    }
}
