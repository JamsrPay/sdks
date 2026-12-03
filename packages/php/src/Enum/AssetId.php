<?php

declare(strict_types=1);

namespace JamsrPay\Enum;

enum AssetId: string
{
    case TRX = 'TRX';
    case USDT = 'USDT';
    case BNB = 'BNB';
    case USDC = 'USDC';
    case DAI = 'DAI';
    case EURC = 'EURC';
    case ETH = 'ETH';
    case POL = 'POL';
    case BTC = 'BTC';
    case LTC = 'LTC';
    case SOL = 'SOL';
}
