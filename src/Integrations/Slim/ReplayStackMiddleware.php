<?php

declare(strict_types=1);

namespace ReplayStack\Sdk\Integrations\Slim;

use ReplayStack\Sdk\Integrations\Psr15\MiddlewareOptions;
use ReplayStack\Sdk\Integrations\Psr15\ReplayStackMiddleware as Psr15Middleware;
use ReplayStack\Sdk\ReplayStack;

/**
 * Convenience subclass for Slim. Slim is PSR-15 compatible, so this is a
 * straight pass-through with a friendlier import path.
 *
 * Usage:
 *     $app->add(new \ReplayStack\Sdk\Integrations\Slim\ReplayStackMiddleware($client));
 */
final class ReplayStackMiddleware extends Psr15Middleware
{
    public function __construct(ReplayStack $client, ?MiddlewareOptions $options = null)
    {
        parent::__construct($client, $options ?? new MiddlewareOptions());
    }
}
