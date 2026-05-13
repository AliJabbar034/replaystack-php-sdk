<?php

declare(strict_types=1);

namespace ReplayStack\Sdk\Enums;

enum EventType: string
{
    case Api = 'api';
    case Queue = 'queue';
    case Webhook = 'webhook';
    case Custom = 'custom';
    case Cron = 'cron';
}
