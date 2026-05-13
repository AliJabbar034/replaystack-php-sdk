<?php

declare(strict_types=1);

namespace ReplayStack\Sdk\Tests\Unit;

use PHPUnit\Framework\TestCase;
use ReplayStack\Sdk\Breadcrumb;
use ReplayStack\Sdk\Context\BreadcrumbScope;
use ReplayStack\Sdk\Enums\LogLevel;

final class BreadcrumbScopeTest extends TestCase
{
    public function testScopedRunIsolatesBreadcrumbs(): void
    {
        self::assertFalse(BreadcrumbScope::isActive());

        $result = BreadcrumbScope::run(function (): array {
            BreadcrumbScope::add(new Breadcrumb('scoped', gmdate('c'), null, LogLevel::Info), 50);
            return BreadcrumbScope::get() ?? [];
        });

        self::assertCount(1, $result);
        self::assertSame('scoped', $result[0]['message']);
        self::assertFalse(BreadcrumbScope::isActive());
    }

    public function testAddOutsideScopeReturnsFalse(): void
    {
        self::assertFalse(BreadcrumbScope::add(new Breadcrumb('x', gmdate('c')), 50));
    }

    public function testMaxBreadcrumbsTrims(): void
    {
        BreadcrumbScope::run(function (): void {
            for ($i = 0; $i < 5; $i++) {
                BreadcrumbScope::add(new Breadcrumb("c{$i}", gmdate('c')), 3);
            }
            $crumbs = BreadcrumbScope::get();
            self::assertCount(3, $crumbs);
            self::assertSame('c2', $crumbs[0]['message']);
            self::assertSame('c4', $crumbs[2]['message']);
        });
    }
}
