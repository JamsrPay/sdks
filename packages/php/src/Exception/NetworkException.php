<?php

declare(strict_types=1);

namespace JamsrPay\Exception;

class NetworkException extends JamsrPayException
{
    public readonly bool $isTimeout;

    public function __construct(string $message, bool $isTimeout = false, ?\Throwable $previous = null)
    {
        parent::__construct(
            $message,
            $isTimeout ? 'REQUEST_TIMEOUT' : 'NETWORK_ERROR',
            $previous
        );
        $this->isTimeout = $isTimeout;
    }
}
