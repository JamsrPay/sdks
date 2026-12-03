<?php

declare(strict_types=1);

namespace JamsrPay\Enum;

enum PaymentIntentStatus: string
{
    case AWAITING_PAYMENT = 'AWAITING_PAYMENT';
    case SUCCEEDED = 'SUCCEEDED';
    case EXPIRED = 'EXPIRED';
}
