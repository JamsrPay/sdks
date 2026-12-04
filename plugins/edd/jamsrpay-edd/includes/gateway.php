<?php

declare(strict_types=1);

use JamsrPay\Exception\JamsrPayException;
use JamsrPay\JamsrPayClient;
use JamsrPayPluginCore\GatewayHelper;

final class JamsrPay_EDD_Gateway
{
    public static function register_gateway(array $gateways): array
    {
        $gateways['jamsrpay'] = [
            'admin_label' => 'JamsrPay Crypto',
            'checkout_label' => (string) self::get_option('jamsrpay_checkout_label', 'Pay with Crypto (JamsrPay)'),
        ];
        return $gateways;
    }

    public static function register_settings_section(array $sections): array
    {
        $sections['jamsrpay'] = 'JamsrPay Crypto';
        return $sections;
    }

    public static function register_settings(array $settings): array
    {
        $webhookUrl = function_exists('home_url') ? home_url('/?edd-listener=jamsrpay') : '/?edd-listener=jamsrpay';
        $settings['jamsrpay'] = [
            [
                'id' => 'jamsrpay_header',
                'name' => 'JamsrPay Settings',
                'type' => 'header',
            ],
            [
                'id' => 'jamsrpay_checkout_label',
                'name' => 'Checkout Label',
                'type' => 'text',
                'std' => 'Pay with Crypto (JamsrPay)',
            ],
            [
                'id' => 'jamsrpay_api_key',
                'name' => 'API Secret Key',
                'desc' => 'Enter apisec_live_* or apisec_test_* (webhook URL: ' . $webhookUrl . ')',
                'type' => 'password',
            ],
            [
                'id' => 'jamsrpay_webhook_secret',
                'name' => 'Webhook Signing Secret',
                'desc' => 'Enter whsec_live_* or whsec_test_*',
                'type' => 'password',
            ],
            [
                'id' => 'jamsrpay_base_url',
                'name' => 'Custom API Base URL (Optional)',
                'type' => 'text',
                'std' => '',
            ],
        ];
        return $settings;
    }

    public static function make_client(?JamsrPayClient $override = null): JamsrPayClient
    {
        if ($override !== null) {
            return $override;
        }
        return GatewayHelper::makeClient((string) self::get_option('jamsrpay_api_key', ''), [
            'base_url' => (string) self::get_option('jamsrpay_base_url', ''),
        ]);
    }

    /**
     * @param array<string, mixed> $purchaseData
     */
    public static function process_checkout(array $purchaseData, ?JamsrPayClient $clientOverride = null): array
    {
        if (function_exists('edd_clear_errors')) {
            edd_clear_errors();
        }

        $currency = function_exists('edd_get_currency') ? (string) edd_get_currency() : 'USD';
        $amount = (string) ($purchaseData['price'] ?? '0');

        $paymentId = edd_insert_payment([
            'price' => $amount,
            'date' => (string) ($purchaseData['date'] ?? date('Y-m-d H:i:s')),
            'user_email' => (string) ($purchaseData['user_email'] ?? ''),
            'purchase_key' => (string) ($purchaseData['purchase_key'] ?? ''),
            'currency' => $currency,
            'downloads' => $purchaseData['downloads'] ?? [],
            'user_info' => $purchaseData['user_info'] ?? [],
            'cart_details' => $purchaseData['cart_details'] ?? [],
            'status' => 'pending',
            'gateway' => 'jamsrpay',
        ]);

        if (!$paymentId) {
            if (function_exists('edd_set_error')) {
                edd_set_error('jamsrpay_insert_failed', 'Unable to create pending EDD payment.');
            }
            if (function_exists('edd_send_back_to_checkout')) {
                edd_send_back_to_checkout('?payment-mode=jamsrpay');
            }
            return ['ok' => false];
        }

        try {
            $returnUrl = function_exists('edd_get_success_page_uri')
                ? (string) edd_get_success_page_uri()
                : '/';

            $checkout = GatewayHelper::createCheckoutIntent(self::make_client($clientOverride), [
                'plugin_prefix' => 'edd',
                'order_id' => (string) $paymentId,
                'amount' => $amount,
                'currency' => $currency,
                'redirect_url' => $returnUrl,
                'title' => 'Download Order #' . $paymentId,
                'idempotency_salt' => (string) ($purchaseData['purchase_key'] ?? ''),
            ]);

            edd_update_payment_meta($paymentId, '_jamsrpay_payment_intent_id', $checkout['payment_intent_id']);
            edd_update_payment_meta($paymentId, '_jamsrpay_checkout_url', $checkout['checkout_url']);
            edd_insert_payment_note($paymentId, 'JamsrPay PaymentIntent created: ' . $checkout['payment_intent_id']);

            if (function_exists('edd_empty_cart')) {
                edd_empty_cart();
            }

            if (function_exists('wp_redirect') && $clientOverride === null) {
                wp_redirect($checkout['checkout_url']);
                exit;
            }

            return [
                'ok' => true,
                'payment_id' => $paymentId,
                'payment_intent_id' => $checkout['payment_intent_id'],
                'checkout_url' => $checkout['checkout_url'],
            ];
        } catch (\Throwable $e) {
            edd_insert_payment_note($paymentId, 'JamsrPay checkout error: ' . $e->getMessage());
            edd_update_payment_status($paymentId, 'failed');
            if (function_exists('edd_set_error')) {
                edd_set_error('jamsrpay_checkout_error', $e->getMessage());
            }
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    public static function listen_for_webhook(): void
    {
        if (!isset($_GET['edd-listener']) || $_GET['edd-listener'] !== 'jamsrpay') {
            return;
        }
        $rawBody = (string) file_get_contents('php://input');
        $headers = GatewayHelper::extractServerHeaders($_SERVER);
        $res = self::handle_webhook_request($rawBody, $headers);
        if (!headers_sent()) {
            http_response_code($res['status']);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode($res['body'], JSON_THROW_ON_ERROR);
        exit;
    }

    /**
     * @param string|array<string, string|list<string>> $headersOrSignature
     * @return array{status: int, body: array<string, mixed>}
     */
    public static function handle_webhook_request(
        string $rawBody,
        string|array $headersOrSignature,
        ?JamsrPayClient $clientOverride = null,
        ?int $nowTimestamp = null
    ): array {
        $secret = trim((string) self::get_option('jamsrpay_webhook_secret', ''));
        if ($secret === '') {
            return ['status' => 500, 'body' => ['error' => 'Webhook signing secret is not configured.']];
        }

        try {
            $rec = GatewayHelper::reconcileWebhook(
                self::make_client($clientOverride),
                $rawBody,
                $headersOrSignature,
                $secret,
                300,
                $nowTimestamp
            );
        } catch (JamsrPayException $e) {
            return ['status' => 401, 'body' => ['error' => $e->getMessage()]];
        } catch (\Throwable $e) {
            return ['status' => 500, 'body' => ['error' => $e->getMessage()]];
        }

        $paymentId = !empty($rec['external_id']) && ctype_digit((string) $rec['external_id'])
            ? (int) $rec['external_id']
            : 0;
        if ($paymentId <= 0 || !edd_get_payment($paymentId)) {
            return ['status' => 404, 'body' => ['error' => 'Matching EDD payment not found.']];
        }

        try {
            $expectedPi = (string) edd_get_payment_meta($paymentId, '_jamsrpay_payment_intent_id', true);
            $expectedAmount = (string) edd_get_payment_amount($paymentId);
            $expectedCurrency = (string) edd_get_payment_currency_code($paymentId);
            GatewayHelper::assertOrderMatches(
                $rec,
                $expectedAmount,
                $expectedCurrency,
                $expectedPi !== '' ? $expectedPi : null,
                (string) $paymentId
            );
        } catch (\Throwable $e) {
            edd_insert_payment_note($paymentId, 'JamsrPay security mismatch: ' . $e->getMessage());
            return ['status' => 400, 'body' => ['error' => $e->getMessage()]];
        }

        edd_update_payment_meta($paymentId, '_jamsrpay_invoice_id', $rec['invoice_id']);
        $currentStatus = (string) edd_get_payment_status($paymentId);

        if ($rec['action'] === 'mark_confirming' && $currentStatus === 'pending') {
            edd_insert_payment_note($paymentId, 'JamsrPay payment detected for invoice ' . $rec['invoice_id'] . '; awaiting confirmations.');
        } elseif ($rec['action'] === 'mark_paid') {
            if ($currentStatus === 'publish' || $currentStatus === 'complete') {
                return ['status' => 200, 'body' => ['received' => true, 'idempotent' => true, 'payment_id' => $paymentId]];
            }
            edd_set_payment_transaction_id($paymentId, $rec['invoice_id']);
            edd_insert_payment_note($paymentId, 'JamsrPay payment confirmed. Invoice: ' . $rec['invoice_id']);
            edd_update_payment_status($paymentId, 'publish');
        } elseif ($rec['action'] === 'mark_expired' && $currentStatus === 'pending') {
            edd_insert_payment_note($paymentId, 'JamsrPay invoice ' . $rec['invoice_id'] . ' expired.');
            edd_update_payment_status($paymentId, 'abandoned');
        }

        return ['status' => 200, 'body' => ['received' => true, 'action' => $rec['action'], 'payment_id' => $paymentId]];
    }

    private static function get_option(string $key, mixed $default = ''): mixed
    {
        if (function_exists('edd_get_option')) {
            return edd_get_option($key, $default);
        }
        return $default;
    }
}
