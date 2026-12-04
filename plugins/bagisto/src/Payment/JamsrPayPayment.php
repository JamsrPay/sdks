<?php

declare(strict_types=1);

namespace JamsrPay\Bagisto\Payment;

use JamsrPayPluginCore\GatewayHelper;
use Webkul\Payment\Payment\Payment;

class JamsrPayPayment extends Payment
{
    protected $code = 'jamsrpay';

    public function getRedirectUrl(): string
    {
        return route('jamsrpay.redirect');
    }

    public function isAvailable(): bool
    {
        if (!$this->getConfigData('active')) {
            return false;
        }
        $cart = $this->getCart();
        $currency = $cart ? (string) $cart->cart_currency_code : 'USD';
        return GatewayHelper::isSupportedCurrency($currency);
    }
}
