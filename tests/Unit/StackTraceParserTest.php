<?php

declare(strict_types=1);

namespace ReplayStack\Sdk\Tests\Unit;

use PHPUnit\Framework\TestCase;
use ReplayStack\Sdk\Internal\StackTraceParser;

final class StackTraceParserTest extends TestCase
{
    public function testParseExceptionEmitsCamelCaseKeys(): void
    {
        try {
            throw new \RuntimeException('boom');
        } catch (\RuntimeException $e) {
            $frames = StackTraceParser::parseException($e);
        }
        self::assertNotEmpty($frames);
        self::assertArrayHasKey('fileName', $frames[0]);
        self::assertArrayHasKey('lineNumber', $frames[0]);
    }

    public function testParseStringV8Format(): void
    {
        $stack = "Error: nope\n    at foo (/tmp/a.js:1:2)\n    at /tmp/b.js:3:4";
        $frames = StackTraceParser::parseString($stack);
        self::assertCount(3, $frames);
        self::assertSame('foo', $frames[1]['functionName']);
        self::assertSame('/tmp/a.js', $frames[1]['fileName']);
        self::assertSame(1, $frames[1]['lineNumber']);
        self::assertSame(2, $frames[1]['columnNumber']);
    }

    public function testParseStringPythonFormat(): void
    {
        $stack = "File \"/tmp/main.py\", line 12, in handle";
        $frames = StackTraceParser::parseString($stack);
        self::assertSame('/tmp/main.py', $frames[0]['fileName']);
        self::assertSame(12, $frames[0]['lineNumber']);
        self::assertSame('handle', $frames[0]['functionName']);
    }
}
