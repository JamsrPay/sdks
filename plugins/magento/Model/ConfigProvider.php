<?php

declare(strict_types=1);

namespace JamsrPay\Gateway\Model;

use Magento\Checkout\Model\ConfigProviderInterface;
use Magento\Framework\UrlInterface;

class ConfigProvider implements ConfigProviderInterface
{
    public function __construct(private readonly UrlInterface $urlBuilder)
    {
    }

    public function getConfig(): array
    {
        return [
            'payment' => [
                Config::CODE => [
                    'redirectUrl' => $this->urlBuilder->getUrl('jamsrpay/checkout/redirect', ['_secure' => true]),
                ],
            ],
        ];
    }
}
