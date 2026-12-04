<?php

declare(strict_types=1);

use JamsrPayPluginCore\GatewayHelper;

class JamsrpayRedirectModuleFrontController extends ModuleFrontController
{
    public function postProcess(): void
    {
        $cart = $this->context->cart;
        if (!$cart || $cart->id_customer == 0 || $cart->id_address_delivery == 0 || !$this->module->active) {
            Tools::redirect('index.php?controller=order&step=1');
            return;
        }

        $customer = new Customer((int) $cart->id_customer);
        if (!Validate::isLoadedObject($customer)) {
            Tools::redirect('index.php?controller=order&step=1');
            return;
        }

        $currency = new Currency((int) $cart->id_currency);
        $total = (float) $cart->getOrderTotal(true, Cart::BOTH);
        $awaitingState = (int) Configuration::get('JAMSRPAY_OS_AWAITING') ?: (int) Configuration::get('PS_OS_BANKWIRE');

        $this->module->validateOrder(
            (int) $cart->id,
            $awaitingState,
            $total,
            $this->module->displayName,
            null,
            [],
            (int) $currency->id,
            false,
            $customer->secure_key
        );

        $orderId = (string) $this->module->currentOrder;
        $returnUrl = $this->context->link->getPageLink('order-confirmation', true, null, [
            'id_cart' => (int) $cart->id,
            'id_module' => (int) $this->module->id,
            'id_order' => (int) $this->module->currentOrder,
            'key' => $customer->secure_key,
        ]);

        $checkout = GatewayHelper::createCheckoutIntent($this->module->makeClient(), [
            'plugin_prefix' => 'prestashop',
            'order_id' => $orderId,
            'amount' => number_format($total, 2, '.', ''),
            'currency' => (string) $currency->iso_code,
            'redirect_url' => $returnUrl,
            'title' => 'PrestaShop Order #' . $orderId,
            'idempotency_salt' => (string) $cart->id,
        ]);

        Tools::redirect($checkout['checkout_url']);
    }
}
