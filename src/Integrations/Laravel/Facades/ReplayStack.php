<?php

declare(strict_types=1);

namespace ReplayStack\Sdk\Integrations\Laravel\Facades;

use Illuminate\Support\Facades\Facade;
use ReplayStack\Sdk\CaptureResponse;

/**
 * @method static void addBreadcrumb(string $message, ?string $category = null, mixed $level = 'info', ?array $metadata = null)
 * @method static void clearBreadcrumbs()
 * @method static array getBreadcrumbs()
 * @method static ?CaptureResponse captureEvent(mixed $event)
 * @method static ?CaptureResponse captureException(\Throwable $exception, array $context = [])
 * @method static void flush(?float $timeoutSeconds = null)
 * @method static void close(?float $timeoutSeconds = null)
 * @method static bool isEnabled()
 *
 * @see \ReplayStack\Sdk\ReplayStack
 */
final class ReplayStack extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \ReplayStack\Sdk\ReplayStack::class;
    }
}
