<?php

declare(strict_types=1);

namespace ReplayStack\Sdk\Enums;

enum EventStatus: string
{
    case Success = 'success';
    case Failed = 'failed';
    case Warning = 'warning';
    case Pending = 'pending';
}
