<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';
require_once dirname(__DIR__, 4) . '/packages/php/src/autoload.php';
require_once __DIR__ . '/MockTransport.php';

use JamsrPay\Exception\WebhookException;
use JamsrPay\Http\HttpRequest;
use JamsrPay\Http\HttpResponse;
use JamsrPay\JamsrPayClient;
use JamsrPay\Webhooks\Webhook;
use JamsrPayPluginCore\GatewayHelper;
use JamsrPayPluginCore\Tests\MockTransport;

$assert = static function (bool $cond, string $msg): void {
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
};

// 1. Decimal & currency validation
$assert(GatewayHelper::formatAmount('0049.9900') === '49.99', 'formatAmount trims zeroes');
$assert(GatewayHelper::formatAmount(100.5) === '100.5', 'formatAmount float');
$assert(GatewayHelper::compareDecimal('49.99', '49.990') === 0, 'compareDecimal eq');
$assert(GatewayHelper::compareDecimal('100.00', '99.99') === 1, 'compareDecimal gt');
$assert(GatewayHelper::compareDecimal('9.99', '10.00') === -1, 'compareDecimal lt');
$assert(GatewayHelper::isSupportedCurrency('usd'), 'USD supported');
$assert(GatewayHelper::isSupportedCurrency('USDT'), 'USDT supported');
$assert(!GatewayHelper::isSupportedCurrency('XYZ'), 'XYZ unsupported');

// 2. PaymentIntent creation + webhook reconciliation
$transport = new MockTransport(static function (HttpRequest $req): HttpResponse {
    if ($req->method === 'POST' && str_ends_with($req->url, '/v1/payment-intents')) {
        return new HttpResponse(201, [], json_encode([
            'id' => 'pay_123',
            'store_id' => 'store_abc',
            'pricing_currency' => 'USD',
            'status' => 'AWAITING_PAYMENT',
            'checkout_url' => 'https://pay-sandbox.jamsrpay.cloud/p/pay_123',
        ], JSON_THROW_ON_ERROR));
    }
    if ($req->method === 'GET' && str_ends_with($req->url, '/v1/invoices/inv_999')) {
        return new HttpResponse(200, [], json_encode([
            'id' => 'inv_999',
            'store_id' => 'store_abc',
            'status' => 'PAID',
            'additional_status' => 'OVERPAID',
            'asset_id' => 'USDT',
            'network_id' => 'TRON_MAINNET',
            'checkout_url' => 'https://pay-sandbox.jamsrpay.cloud/p/pay_123',
            'amounts' => [
                'pricing' => ['currency' => 'USD', 'decimals' => 2, 'atomic' => '4999', 'formatted' => '49.99', 'display' => '49.99 USD'],
                'paid' => ['currency' => 'USDT', 'decimals' => 6, 'atomic' => '51000000', 'formatted' => '51.000000', 'display' => '51.000000 USDT'],
            ],
            'payment_intent' => [
                'id' => 'pay_123',
                'external_id' => 'order_1042',
                'redirect_url' => 'https://merchant.example/return',
            ],
            'transactions' => [
                ['block_number' => 123, 'transaction_id' => ['hash' => '0xabc123']],
            ],
        ], JSON_THROW_ON_ERROR));
    }
    return new HttpResponse(404, [], '{}');
});

$client = new JamsrPayClient('apisec_test_plugin_key', [], $transport);
$checkout = GatewayHelper::createCheckoutIntent($client, [
    'plugin_prefix' => 'test',
    'order_id' => 'order_1042',
    'amount' => '49.99',
    'currency' => 'usd',
    'redirect_url' => 'https://merchant.example/return',
    'title' => 'Order #1042',
]);
$assert($checkout['payment_intent_id'] === 'pay_123', 'created intent id');
$assert($checkout['checkout_url'] === 'https://pay-sandbox.jamsrpay.cloud/p/pay_123', 'created checkout_url');

$secret = 'whsec_test_plugin_secret';
$now = 1764768000;
$raw = json_encode([
    'type' => 'invoice.paid',
    'data' => [
        'invoice_id' => 'inv_999',
        'store_id' => 'store_abc',
        'paid_amount' => ['atomic' => '51000000', 'decimals' => 6, 'formatted' => '51.000000'],
        'status' => 'PAID',
        'additional_status' => 'OVERPAID',
    ],
], JSON_THROW_ON_ERROR);
$sig = Webhook::signPayload($raw, $secret, $now);
$headers = GatewayHelper::extractServerHeaders(['HTTP_WEBHOOK_SIGNATURE' => $sig]);

$rec = GatewayHelper::reconcileWebhook($client, $raw, $headers, $secret, 300, $now);
$assert($rec['action'] === 'mark_paid', 'action mark_paid');
$assert($rec['external_id'] === 'order_1042', 'reconciled external_id');
$assert($rec['tx_hashes'] === ['0xabc123'], 'extracted tx hashes');

GatewayHelper::assertOrderMatches($rec, '49.99', 'USD', 'pay_123', 'order_1042');

// Mismatch protection
$threw = false;
try {
    GatewayHelper::assertOrderMatches($rec, '99.99', 'USD', 'pay_123', 'order_1042');
} catch (\RuntimeException) {
    $threw = true;
}
$assert($threw, 'amount mismatch rejects');

// Bad signature protection
$badSigThrew = false;
try {
    GatewayHelper::reconcileWebhook($client, $raw, 't=1764768000,v1=' . str_repeat('0', 64), $secret, 300, $now);
} catch (WebhookException) {
    $badSigThrew = true;
}
$assert($badSigThrew, 'invalid signature throws WebhookException');

echo "PASS: shared PHP plugin core\n";
