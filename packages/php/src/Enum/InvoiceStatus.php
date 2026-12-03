<?php

declare(strict_types=1);

namespace JamsrPay\Enum;

enum InvoiceStatus: string
{
    case AWAITING_PAYMENT = 'AWAITING_PAYMENT';
    case PAID = 'PAID';
    case CONFIRMING = 'CONFIRMING';
    case EXPIRED = 'EXPIRED';
}
