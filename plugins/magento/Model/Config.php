<?php

declare(strict_types=1);

namespace JamsrPay\Gateway\Model;

use JamsrPay\JamsrPayClient;
use JamsrPayPluginCore\GatewayHelper;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

class Config
{
    public const CODE = 'jamsrpay';
    private const PATH_PREFIX = 'payment/jamsrpay/';

    public function __construct(private readonly ScopeConfigInterface $scopeConfig)
    {
    }

    public function getApiKey(?int $storeId = null): string
    {
        return trim((string) $this->scopeConfig->getValue(self::PATH_PREFIX . 'api_key', ScopeInterface::SCOPE_STORE, $storeId));
    }

    public function getWebhookSecret(?int $storeId = null): string
    {
        return trim((string) $this->scopeConfig->getValue(self::PATH_PREFIX . 'webhook_secret', ScopeInterface::SCOPE_STORE, $storeId));
    }

    public function getEnvironment(?int $storeId = null): string
    {
        return trim((string) ($this->scopeConfig->getValue(self::PATH_PREFIX . 'environment', ScopeInterface::SCOPE_STORE, $storeId) ?: 'auto'));
    }

    public function getCustomBaseUrl(?int $storeId = null): string
    {
        return trim((string) $this->scopeConfig->getValue(self::PATH_PREFIX . 'custom_base_url', ScopeInterface::SCOPE_STORE, $storeId));
    }

    public function makeClient(?int $storeId = null): JamsrPayClient
    {
        $opts = [];
        $env = $this->getEnvironment($storeId);
        if ($env !== '' && $env !== 'auto') {
            $opts['environment'] = $env;
        }
        $base = $this->getCustomBaseUrl($storeId);
        if ($base !== '') {
            $opts['base_url'] = $base;
        }
        return GatewayHelper::makeClient($this->getApiKey($storeId), $opts);
    }
}
