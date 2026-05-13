<?php

declare(strict_types=1);

namespace ReplayStack\Sdk\Enums;

enum AuthMode: string
{
    case Bearer = 'bearer';
    case Basic = 'basic';
    case ApiKey = 'api_key';
    case Cookie = 'cookie';
    case Other = 'other';
    case None = 'none';
}
