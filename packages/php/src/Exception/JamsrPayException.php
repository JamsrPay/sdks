<?php

declare(strict_types=1);

namespace JamsrPay\Exception;

use RuntimeException;

class JamsrPayException extends RuntimeException
{
    public readonly string $errorCode;

    public function __construct(string $message, string $errorCode = 'JAMSRPAY_ERROR', ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
        $this->errorCode = $errorCode;
    }
}
