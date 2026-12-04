<?php

declare(strict_types=1);

use JamsrPay\Exception\JamsrPayException;
use JamsrPay\JamsrPayClient;
use JamsrPayPluginCore\GatewayHelper;

class WC_Gateway_JamsrPay extends \WC_Payment_Gateway
{
    public string $api_key = '';
    public string $webhook_secret = '';
    public string $environment_override = 'auto';
    public string $custom_base_url = '';
    public string $paid_order_status = 'auto';
    public string $debug_log = 'no';

    private ?JamsrPayClient $clientOverride = null;

    public function __construct(?JamsrPayClient $clientOverride = null)
    {
        $this->clientOverride = $clientOverride;
        $this->id = 'jamsrpay';
        $this->method_title = __('JamsrPay Crypto Payments', 'jamsrpay-woocommerce');
        $this->method_description = __(
            'Accept cryptocurrency payments via JamsrPay hosted checkout with real-time HMAC-verified webhooks.',
            'jamsrpay-woocommerce'
        );
        $this->has_fields = false;
        $this->supports = ['products'];

        $this->init_form_fields();
        $this->init_settings();

        $this->title = (string) $this->get_option('title', __('Pay with Crypto (JamsrPay)', 'jamsrpay-woocommerce'));
        $this->description = (string) $this->get_option(
            'description',
            __('Pay securely using USDT, USDC, BTC, ETH, SOL, TRX, BNB, LTC, or POL.', 'jamsrpay-woocommerce')
        );
        $this->enabled = (string) $this->get_option('enabled', 'no');
        $this->api_key = trim((string) $this->get_option('api_key', ''));
        $this->webhook_secret = trim((string) $this->get_option('webhook_secret', ''));
        $this->environment_override = (string) $this->get_option('environment_override', 'auto');
        $this->custom_base_url = trim((string) $this->get_option('custom_base_url', ''));
        $this->paid_order_status = (string) $this->get_option('paid_order_status', 'auto');
        $this->debug_log = (string) $this->get_option('debug_log', 'no');

        if (function_exists('add_action')) {
            add_action('woocommerce_update_options_payment_gateways_' . $this->id, [$this, 'process_admin_options']);
            add_action('woocommerce_api_wc_gateway_jamsrpay', [$this, 'handle_webhook']);
        }
    }

    public function init_form_fields(): void
    {
        $webhookUrl = function_exists('WC') && WC() && method_exists(WC(), 'api_request_url')
            ? WC()->api_request_url('wc_gateway_jamsrpay')
            : '/?wc-api=wc_gateway_jamsrpay';

        $this->form_fields = [
            'enabled' => [
                'title' => __('Enable/Disable', 'jamsrpay-woocommerce'),
                'type' => 'checkbox',
                'label' => __('Enable JamsrPay Crypto Payments', 'jamsrpay-woocommerce'),
                'default' => 'no',
            ],
            'title' => [
                'title' => __('Title', 'jamsrpay-woocommerce'),
                'type' => 'text',
                'description' => __('Payment method title shown to buyers during checkout.', 'jamsrpay-woocommerce'),
                'default' => __('Pay with Crypto (JamsrPay)', 'jamsrpay-woocommerce'),
                'desc_tip' => true,
            ],
            'description' => [
                'title' => __('Description', 'jamsrpay-woocommerce'),
                'type' => 'textarea',
                'description' => __('Payment method description shown to buyers during checkout.', 'jamsrpay-woocommerce'),
                'default' => __('Pay securely with USDT, USDC, BTC, ETH, SOL, TRX, BNB, LTC, or POL via JamsrPay.', 'jamsrpay-woocommerce'),
            ],
            'api_key' => [
                'title' => __('API Secret Key', 'jamsrpay-woocommerce'),
                'type' => 'password',
                'description' => __('Enter your JamsrPay API key (apisec_live_* for production or apisec_test_* for sandbox).', 'jamsrpay-woocommerce'),
                'default' => '',
            ],
            'webhook_secret' => [
                'title' => __('Webhook Signing Secret', 'jamsrpay-woocommerce'),
                'type' => 'password',
                'description' => sprintf(
                    /* translators: %s: webhook endpoint URL */
                    __('Enter your whsec_live_* or whsec_test_* secret. Configure this webhook endpoint in JamsrPay: %s', 'jamsrpay-woocommerce'),
                    $webhookUrl
                ),
                'default' => '',
            ],
            'paid_order_status' => [
                'title' => __('Paid Order Status', 'jamsrpay-woocommerce'),
                'type' => 'select',
                'default' => 'auto',
                'options' => [
                    'auto' => __('Default (WooCommerce decides Processing vs Completed)', 'jamsrpay-woocommerce'),
                    'processing' => __('Processing', 'jamsrpay-woocommerce'),
                    'completed' => __('Completed', 'jamsrpay-woocommerce'),
                ],
            ],
            'environment_override' => [
                'title' => __('Environment', 'jamsrpay-woocommerce'),
                'type' => 'select',
                'default' => 'auto',
                'description' => __('Leave as Auto-detect unless overriding the API key prefix.', 'jamsrpay-woocommerce'),
                'options' => [
                    'auto' => __('Auto-detect from API key prefix', 'jamsrpay-woocommerce'),
                    'production' => __('Production (api.jamsrpay.cloud)', 'jamsrpay-woocommerce'),
                    'sandbox' => __('Sandbox (api-sandbox.jamsrpay.cloud)', 'jamsrpay-woocommerce'),
                ],
            ],
            'custom_base_url' => [
                'title' => __('Custom API Base URL (Optional)', 'jamsrpay-woocommerce'),
                'type' => 'text',
                'description' => __('Optional override for self-hosted/proxy environments. Leave blank in normal use.', 'jamsrpay-woocommerce'),
                'default' => '',
            ],
            'debug_log' => [
                'title' => __('Debug Logging', 'jamsrpay-woocommerce'),
                'type' => 'checkbox',
                'label' => __('Log JamsrPay checkout and webhook events to WooCommerce logs', 'jamsrpay-woocommerce'),
                'default' => 'no',
            ],
        ];
    }

    public function is_available(): bool
    {
        if ($this->enabled !== 'yes' || $this->api_key === '' || $this->webhook_secret === '') {
            return false;
        }
        $currency = function_exists('get_woocommerce_currency') ? (string) get_woocommerce_currency() : 'USD';
        return GatewayHelper::isSupportedCurrency($currency);
    }

    public function get_client(): JamsrPayClient
    {
        if ($this->clientOverride !== null) {
            return $this->clientOverride;
        }
        $options = [];
        if ($this->environment_override !== 'auto') {
            $options['environment'] = $this->environment_override;
        }
        if ($this->custom_base_url !== '') {
            $options['base_url'] = $this->custom_base_url;
        }
        return GatewayHelper::makeClient($this->api_key, $options);
    }

    /**
     * @return array{result: string, redirect?: string}
     */
    public function process_payment($order_id): array
    {
        $order = function_exists('wc_get_order') ? wc_get_order($order_id) : null;
        if (!$order) {
            if (function_exists('wc_add_notice')) {
                wc_add_notice(__('Unable to locate WooCommerce order.', 'jamsrpay-woocommerce'), 'error');
            }
            return ['result' => 'failure'];
        }

        try {
            $checkout = GatewayHelper::createCheckoutIntent($this->get_client(), [
                'plugin_prefix' => 'wc',
                'order_id' => (string) $order->get_id(),
                'amount' => (string) $order->get_total(),
                'currency' => (string) $order->get_currency(),
                'redirect_url' => (string) $this->get_return_url($order),
                'title' => sprintf('Order #%s', $order->get_order_number()),
                'description' => sprintf('WooCommerce order #%s', $order->get_order_number()),
                'idempotency_salt' => method_exists($order, 'get_order_key') ? (string) $order->get_order_key() : '',
            ]);

            $order->update_meta_data('_jamsrpay_payment_intent_id', $checkout['payment_intent_id']);
            $order->update_meta_data('_jamsrpay_checkout_url', $checkout['checkout_url']);
            $order->update_status('pending', __('Awaiting JamsrPay crypto payment.', 'jamsrpay-woocommerce'));
            $order->save();

            if (function_exists('WC') && WC() && isset(WC()->cart) && WC()->cart) {
                WC()->cart->empty_cart();
            }

            $this->log('Created PaymentIntent ' . $checkout['payment_intent_id'] . ' for order #' . $order->get_id());

            return [
                'result' => 'success',
                'redirect' => $checkout['checkout_url'],
            ];
        } catch (\Throwable $e) {
            $this->log('Checkout error for order #' . $order_id . ': ' . $e->getMessage(), 'error');
            if (function_exists('wc_add_notice')) {
                wc_add_notice(
                    __('Payment initialization failed: ', 'jamsrpay-woocommerce') . $e->getMessage(),
                    'error'
                );
            }
            return ['result' => 'failure'];
        }
    }

    /**
     * Entrypoint registered with WooCommerce API (?wc-api=wc_gateway_jamsrpay).
     */
    public function handle_webhook(): void
    {
        $rawBody = (string) file_get_contents('php://input');
        $headers = GatewayHelper::extractServerHeaders($_SERVER);
        $res = $this->process_webhook_request($rawBody, $headers);

        if (!headers_sent()) {
            http_response_code($res['status']);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode($res['body'], JSON_THROW_ON_ERROR);
        exit;
    }

    /**
     * Pure testable webhook handler returning HTTP status + JSON body.
     *
     * @param string|array<string, string|list<string>> $headersOrSignature
     * @return array{status: int, body: array<string, mixed>}
     */
    public function process_webhook_request(
        string $rawBody,
        string|array $headersOrSignature,
        ?int $nowTimestamp = null
    ): array {
        if ($this->webhook_secret === '') {
            return ['status' => 500, 'body' => ['error' => 'Webhook signing secret is not configured.']];
        }

        try {
            $rec = GatewayHelper::reconcileWebhook(
                $this->get_client(),
                $rawBody,
                $headersOrSignature,
                $this->webhook_secret,
                300,
                $nowTimestamp
            );
        } catch (JamsrPayException $e) {
            $this->log('Webhook rejected: ' . $e->getMessage(), 'warning');
            return ['status' => 401, 'body' => ['error' => $e->getMessage()]];
        } catch (\Throwable $e) {
            $this->log('Webhook reconciliation error: ' . $e->getMessage(), 'error');
            return ['status' => 500, 'body' => ['error' => $e->getMessage()]];
        }

        $order = $this->find_order_for_reconciled($rec);
        if (!$order) {
            return ['status' => 404, 'body' => ['error' => 'Matching WooCommerce order not found.']];
        }

        try {
            $expectedPi = (string) $order->get_meta('_jamsrpay_payment_intent_id');
            GatewayHelper::assertOrderMatches(
                $rec,
                (string) $order->get_total(),
                (string) $order->get_currency(),
                $expectedPi !== '' ? $expectedPi : null,
                (string) $order->get_id()
            );
        } catch (\Throwable $e) {
            $this->log('Order verification mismatch on order #' . $order->get_id() . ': ' . $e->getMessage(), 'error');
            $order->add_order_note('JamsrPay security check rejected webhook: ' . $e->getMessage());
            $order->save();
            return ['status' => 400, 'body' => ['error' => $e->getMessage()]];
        }

        $order->update_meta_data('_jamsrpay_invoice_id', $rec['invoice_id']);
        if ($rec['asset_id'] !== null) {
            $order->update_meta_data('_jamsrpay_asset_id', $rec['asset_id']);
        }
        if ($rec['network_id'] !== null) {
            $order->update_meta_data('_jamsrpay_network_id', $rec['network_id']);
        }
        if ($rec['tx_hashes'] !== []) {
            $order->update_meta_data('_jamsrpay_tx_hashes', implode(',', $rec['tx_hashes']));
        }

        switch ($rec['action']) {
            case 'created':
                $order->add_order_note(sprintf(
                    'JamsrPay invoice %s created (%s on %s).',
                    $rec['invoice_id'],
                    (string) ($rec['asset_id'] ?? 'crypto'),
                    (string) ($rec['network_id'] ?? 'network')
                ));
                $order->save();
                break;

            case 'mark_confirming':
                if (!$order->is_paid()) {
                    $statusLabel = $order->get_status();
                    if ($statusLabel === 'pending') {
                        $order->update_status(
                            'on-hold',
                            sprintf(
                                'JamsrPay payment detected for invoice %s (%s). Waiting for confirmations.',
                                $rec['invoice_id'],
                                $rec['event_type']
                            )
                        );
                    } else {
                        $order->add_order_note(sprintf('JamsrPay confirmation update (%s) for invoice %s.', $rec['event_type'], $rec['invoice_id']));
                        $order->save();
                    }
                }
                break;

            case 'mark_paid':
                if ($order->is_paid()) {
                    $order->save();
                    return ['status' => 200, 'body' => ['received' => true, 'idempotent' => true, 'order_id' => $order->get_id()]];
                }

                $additional = $rec['additional_status'] ? " [{$rec['additional_status']}]" : '';
                $txNote = $rec['tx_hashes'] !== [] ? ' TX: ' . implode(', ', $rec['tx_hashes']) : '';
                $order->add_order_note(sprintf(
                    'JamsrPay payment confirmed%s. Invoice: %s, Paid: %s %s.%s',
                    $additional,
                    $rec['invoice_id'],
                    (string) ($rec['paid_amount'] ?? ''),
                    (string) ($rec['paid_currency'] ?? ''),
                    $txNote
                ));
                $order->payment_complete($rec['invoice_id']);
                if ($this->paid_order_status === 'completed' || $this->paid_order_status === 'processing') {
                    $order->update_status($this->paid_order_status);
                }
                $order->save();
                break;

            case 'mark_expired':
                if (!$order->is_paid() && $order->get_status() === 'pending') {
                    $order->update_status('cancelled', sprintf('JamsrPay invoice %s expired without payment.', $rec['invoice_id']));
                }
                break;
        }

        return [
            'status' => 200,
            'body' => [
                'received' => true,
                'action' => $rec['action'],
                'order_id' => $order->get_id(),
                'invoice_id' => $rec['invoice_id'],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $rec
     */
    private function find_order_for_reconciled(array $rec): ?object
    {
        if (!empty($rec['payment_intent_id']) && function_exists('wc_get_orders')) {
            $orders = wc_get_orders([
                'limit' => 1,
                'meta_key' => '_jamsrpay_payment_intent_id',
                'meta_value' => (string) $rec['payment_intent_id'],
            ]);
            if (is_array($orders) && isset($orders[0]) && is_object($orders[0])) {
                return $orders[0];
            }
        }
        if (!empty($rec['external_id']) && function_exists('wc_get_order') && ctype_digit((string) $rec['external_id'])) {
            $order = wc_get_order((int) $rec['external_id']);
            if ($order) {
                return $order;
            }
        }
        return null;
    }

    private function log(string $message, string $level = 'info'): void
    {
        if ($this->debug_log !== 'yes' && $level === 'info') {
            return;
        }
        if (function_exists('wc_get_logger')) {
            $logger = wc_get_logger();
            $logger->log($level, $message, ['source' => 'jamsrpay']);
        }
    }
}
