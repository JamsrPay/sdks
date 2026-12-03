<?php

declare(strict_types=1);

namespace JamsrPay\Exception;

class ConfigException extends JamsrPayException
{
    public function __construct(string $message, string $errorCode = 'CONFIG_ERROR')
    {
        parent::__construct($message, $errorCode);
    }
}
