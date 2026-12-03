<?php

declare(strict_types=1);

namespace JamsrPay\Enum;

enum InvoiceAdditionalStatus: string
{
    case OVERPAID = 'OVERPAID';
    case PARTIALLY_PAID = 'PARTIALLY_PAID';
    case MARKED_PAID = 'MARKED_PAID';
}
