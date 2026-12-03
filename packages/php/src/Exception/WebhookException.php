<?php

declare(strict_types=1);

namespace JamsrPay\Exception;

class WebhookException extends JamsrPayException
{
    public const SIGNATURE_MISSING = 'WEBHOOK_SIGNATURE_MISSING';
    public const SIGNATURE_INVALID_FORMAT = 'WEBHOOK_SIGNATURE_INVALID_FORMAT';
    public const TIMESTAMP_EXPIRED = 'WEBHOOK_TIMESTAMP_EXPIRED';
    public const SIGNATURE_MISMATCH = 'WEBHOOK_SIGNATURE_MISMATCH';
    public const INVALID_PAYLOAD = 'WEBHOOK_INVALID_PAYLOAD';

    public function __construct(string $message, string $errorCode)
    {
        parent::__construct($message, $errorCode);
    }
}
