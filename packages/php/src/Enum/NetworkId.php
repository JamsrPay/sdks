<?php

declare(strict_types=1);

namespace JamsrPay\Enum;

enum NetworkId: string
{
    case TRON_MAINNET = 'TRON_MAINNET';
    case TRON_NILE = 'TRON_NILE';
    case BSC_MAINNET = 'BSC_MAINNET';
    case BSC_TESTNET = 'BSC_TESTNET';
    case ETH_MAINNET = 'ETH_MAINNET';
    case ETH_SEPOLIA = 'ETH_SEPOLIA';
    case POL_MAINNET = 'POL_MAINNET';
    case POL_AMOY = 'POL_AMOY';
    case BTC_MAINNET = 'BTC_MAINNET';
    case BTC_TESTNET = 'BTC_TESTNET';
    case LTC_MAINNET = 'LTC_MAINNET';
    case LTC_TESTNET = 'LTC_TESTNET';
    case SOL_MAINNET = 'SOL_MAINNET';
    case SOL_DEVNET = 'SOL_DEVNET';
}
