<?php

declare(strict_types=1);

namespace JamsrPay\Gateway\Model;

use JamsrPayPluginCore\GatewayHelper;
use Magento\Payment\Model\Method\AbstractMethod;

class PaymentMethod extends AbstractMethod
{
    protected $_code = Config::CODE;
    protected $_isGateway = true;
    protected $_canOrder = true;
    protected $_canAuthorize = true;
    protected $_canCapture = true;
    protected $_canUseCheckout = true;
    protected $_isInitializeNeeded = true;

    public function canUseForCurrency($currencyCode): bool
    {
        return GatewayHelper::isSupportedCurrency((string) $currencyCode);
    }
}
