<?php

declare(strict_types=1);

namespace JamsrPay\Enum;

enum FiatCurrencyId: string
{
    case USD = 'USD';
    case EUR = 'EUR';
    case GBP = 'GBP';
    case INR = 'INR';
    case CAD = 'CAD';
    case CHF = 'CHF';
    case HKD = 'HKD';
    case ILS = 'ILS';
    case JPY = 'JPY';
    case PHP = 'PHP';
}
