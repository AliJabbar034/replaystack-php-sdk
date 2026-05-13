<?php

declare(strict_types=1);

namespace ReplayStack\Sdk\Integrations\Symfony;

use ReplayStack\Sdk\Integrations\Symfony\DependencyInjection\ReplayStackExtension;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\HttpKernel\Bundle\Bundle;

final class ReplayStackBundle extends Bundle
{
    public function getContainerExtension(): ?ExtensionInterface
    {
        return new ReplayStackExtension();
    }
}
