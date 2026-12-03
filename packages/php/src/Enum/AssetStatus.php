<?php

declare(strict_types=1);

namespace JamsrPay\Enum;

enum AssetStatus: string
{
    case ACTIVE = 'ACTIVE';
    case DISABLED = 'DISABLED';
    case DEPRECATED = 'DEPRECATED';
}
