<?php

declare(strict_types=1);

namespace JamsrPay\Enum;

enum AssetType: string
{
    case NATIVE = 'NATIVE';
    case TOKEN = 'TOKEN';
}
