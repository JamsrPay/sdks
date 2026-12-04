<?php

namespace Opencart\Catalog\Model\Extension\Jamsrpay\Payment;

use JamsrPayPluginCore\GatewayHelper;

class Jamsrpay extends \Opencart\System\Engine\Model
{
    public function getMethods(array $address = []): array
    {
        $this->load->language('extension/jamsrpay/payment/jamsrpay');

        $currency = (string) ($this->session->data['currency'] ?? $this->config->get('config_currency') ?? 'USD');
        if (!GatewayHelper::isSupportedCurrency($currency)) {
            return [];
        }

        return [
            'code' => 'jamsrpay',
            'name' => $this->language->get('heading_title'),
            'option' => [
                'jamsrpay' => [
                    'code' => 'jamsrpay.jamsrpay',
                    'name' => $this->language->get('heading_title'),
                ],
            ],
            'sort_order' => (int) $this->config->get('payment_jamsrpay_sort_order'),
        ];
    }
}
