<?php

declare(strict_types=1);

// Minimal WordPress & WooCommerce stubs for isolated plugin verification.
if (!defined('ABSPATH')) {
    define('ABSPATH', __DIR__ . '/');
}

class WC_Payment_Gateway
{
    public string $id = '';
    public string $method_title = '';
    public string $method_description = '';
    public bool $has_fields = false;
    public array $supports = [];
    public string $title = '';
    public string $description = '';
    public string $enabled = 'no';
    public array $form_fields = [];
    public array $settings = [];

    public function init_settings(): void
    {
        $this->settings = get_option('woocommerce_' . $this->id . '_settings', []);
    }

    public function get_option(string $key, mixed $default = ''): mixed
    {
        return $this->settings[$key] ?? $default;
    }

    public function get_return_url(object $order): string
    {
        return 'https://store.example/checkout/order-received/' . $order->get_id();
    }

    public function process_admin_options(): bool
    {
        return true;
    }
}

function __(string $text, string $domain = ''): string
{
    return $text;
}

function add_action(string $hook, callable $fn): void
{
}

function add_filter(string $hook, callable $fn): void
{
}

$GLOBALS['wc_test_options'] = [
    'woocommerce_jamsrpay_settings' => [
        'enabled' => 'yes',
        'title' => 'Crypto (JamsrPay)',
        'api_key' => 'apisec_test_wc_secret',
        'webhook_secret' => 'whsec_test_wc_secret',
        'paid_order_status' => 'completed',
    ],
];
$GLOBALS['wc_test_currency'] = 'USD';
$GLOBALS['wc_test_orders'] = [];
$GLOBALS['wc_test_notices'] = [];
$GLOBALS['wc_test_cart_emptied'] = false;

function get_option(string $name, mixed $default = false): mixed
{
    return $GLOBALS['wc_test_options'][$name] ?? $default;
}

function get_woocommerce_currency(): string
{
    return $GLOBALS['wc_test_currency'];
}

function wc_add_notice(string $msg, string $type = 'notice'): void
{
    $GLOBALS['wc_test_notices'][] = [$type, $msg];
}

class WC_Stub_Cart
{
    public function empty_cart(): void
    {
        $GLOBALS['wc_test_cart_emptied'] = true;
    }
}

class WC_Stub_Instance
{
    public WC_Stub_Cart $cart;
    public function __construct()
    {
        $this->cart = new WC_Stub_Cart();
    }
    public function api_request_url(string $api): string
    {
        return 'https://store.example/?wc-api=' . $api;
    }
}

function WC(): WC_Stub_Instance
{
    static $wc = null;
    if ($wc === null) {
        $wc = new WC_Stub_Instance();
    }
    return $wc;
}

class WC_Stub_Order
{
    public int $id;
    public string $total;
    public string $currency;
    public string $status = 'pending';
    public bool $paid = false;
    public array $meta = [];
    public array $notes = [];
    public ?string $txId = null;

    public function __construct(int $id, string $total, string $currency)
    {
        $this->id = $id;
        $this->total = $total;
        $this->currency = $currency;
    }

    public function get_id(): int { return $this->id; }
    public function get_order_number(): string { return (string) $this->id; }
    public function get_order_key(): string { return 'wc_order_key_' . $this->id; }
    public function get_total(): string { return $this->total; }
    public function get_currency(): string { return $this->currency; }
    public function get_status(): string { return $this->status; }
    public function is_paid(): bool { return $this->paid; }
    public function get_meta(string $key): mixed { return $this->meta[$key] ?? ''; }
    public function update_meta_data(string $key, mixed $val): void { $this->meta[$key] = $val; }
    public function update_status(string $status, string $note = ''): void
    {
        $this->status = $status;
        if ($note !== '') {
            $this->notes[] = $note;
        }
    }
    public function add_order_note(string $note): void { $this->notes[] = $note; }
    public function payment_complete(string $txId): void
    {
        $this->paid = true;
        $this->txId = $txId;
        $this->status = 'processing';
    }
    public function save(): void {}
}

function wc_get_order(int $id): ?WC_Stub_Order
{
    return $GLOBALS['wc_test_orders'][$id] ?? null;
}

function wc_get_orders(array $args): array
{
    if (($args['meta_key'] ?? '') === '_jamsrpay_payment_intent_id') {
        $target = (string) ($args['meta_value'] ?? '');
        foreach ($GLOBALS['wc_test_orders'] as $order) {
            if (($order->meta['_jamsrpay_payment_intent_id'] ?? '') === $target) {
                return [$order];
            }
        }
    }
    return [];
}

require_once __DIR__ . '/../jamsrpay-woocommerce/includes/bootstrap.php';
require_once dirname(__DIR__, 2) . '/_shared/php/tests/MockTransport.php';
require_once __DIR__ . '/../jamsrpay-woocommerce/includes/class-wc-gateway-jamsrpay.php';

use JamsrPay\Http\HttpRequest;
use JamsrPay\Http\HttpResponse;
use JamsrPay\JamsrPayClient;
use JamsrPay\Webhooks\Webhook;
use JamsrPayPluginCore\Tests\MockTransport;

$assert = static function (bool $cond, string $msg): void {
    if (!$cond) {
        fwrite(STDERR, "FAIL (WooCommerce): {$msg}\n");
        exit(1);
    }
};

$invoiceStatus = 'AWAITING_PAYMENT';
$transport = new MockTransport(static function (HttpRequest $req) use (&$invoiceStatus): HttpResponse {
    if ($req->method === 'POST' && str_ends_with($req->url, '/v1/payment-intents')) {
        return new HttpResponse(201, [], json_encode([
            'id' => 'pay_wc_1',
            'store_id' => 'store_wc',
            'pricing_currency' => 'USD',
            'status' => 'AWAITING_PAYMENT',
            'checkout_url' => 'https://pay-sandbox.jamsrpay.cloud/p/pay_wc_1',
        ], JSON_THROW_ON_ERROR));
    }
    if ($req->method === 'GET' && str_ends_with($req->url, '/v1/invoices/inv_wc_1')) {
        return new HttpResponse(200, [], json_encode([
            'id' => 'inv_wc_1',
            'store_id' => 'store_wc',
            'status' => $invoiceStatus,
            'asset_id' => 'USDT',
            'network_id' => 'TRON_MAINNET',
            'checkout_url' => 'https://pay-sandbox.jamsrpay.cloud/p/pay_wc_1',
            'amounts' => [
                'pricing' => ['currency' => 'USD', 'decimals' => 2, 'atomic' => '4999', 'formatted' => '49.99', 'display' => '49.99 USD'],
                'paid' => ['currency' => 'USDT', 'decimals' => 6, 'atomic' => '50000000', 'formatted' => '50.000000', 'display' => '50.000000 USDT'],
            ],
            'payment_intent' => ['id' => 'pay_wc_1', 'external_id' => '101'],
            'transactions' => [['block_number' => 99, 'transaction_id' => ['hash' => '0xwc_tx']]],
        ], JSON_THROW_ON_ERROR));
    }
    return new HttpResponse(404, [], '{}');
});

$client = new JamsrPayClient('apisec_test_wc_secret', [], $transport);
$gw = new WC_Gateway_JamsrPay($client);

$assert($gw->is_available(), 'gateway available for USD');
$GLOBALS['wc_test_currency'] = 'XXX';
$assert(!$gw->is_available(), 'gateway disabled for unsupported currency');
$GLOBALS['wc_test_currency'] = 'USD';

$order = new WC_Stub_Order(101, '49.99', 'USD');
$GLOBALS['wc_test_orders'][101] = $order;

$checkoutRes = $gw->process_payment(101);
$assert($checkoutRes['result'] === 'success', 'process_payment succeeded');
$assert($checkoutRes['redirect'] === 'https://pay-sandbox.jamsrpay.cloud/p/pay_wc_1', 'redirect matches checkout_url');
$assert($GLOBALS['wc_test_cart_emptied'], 'cart emptied');
$assert($order->meta['_jamsrpay_payment_intent_id'] === 'pay_wc_1', 'saved payment_intent_id');

// Webhook: invalid sig -> 401
$now = 1764768000;
$secret = 'whsec_test_wc_secret';
$badRes = $gw->process_webhook_request('{"type":"invoice.paid","data":{"invoice_id":"inv_wc_1","store_id":"store_wc"}}', 't=1764768000,v1=' . str_repeat('0', 64), $now);
$assert($badRes['status'] === 401, 'invalid sig returns 401');

// Webhook: payment_detected -> on-hold
$invoiceStatus = 'CONFIRMING';
$detRaw = json_encode(['type' => 'invoice.payment_detected', 'data' => ['invoice_id' => 'inv_wc_1', 'store_id' => 'store_wc']], JSON_THROW_ON_ERROR);
$detRes = $gw->process_webhook_request($detRaw, Webhook::signPayload($detRaw, $secret, $now), $now);
$assert($detRes['status'] === 200 && $order->status === 'on-hold', 'payment_detected puts order on-hold');

// Webhook: paid -> completed + idempotent replay
$invoiceStatus = 'PAID';
$paidRaw = json_encode(['type' => 'invoice.paid', 'data' => ['invoice_id' => 'inv_wc_1', 'store_id' => 'store_wc', 'status' => 'PAID']], JSON_THROW_ON_ERROR);
$paidSig = Webhook::signPayload($paidRaw, $secret, $now);
$paidRes = $gw->process_webhook_request($paidRaw, $paidSig, $now);
$assert($paidRes['status'] === 200 && $order->paid && $order->status === 'completed', 'invoice.paid completes order');

$replayRes = $gw->process_webhook_request($paidRaw, $paidSig, $now);
$assert($replayRes['status'] === 200 && ($replayRes['body']['idempotent'] ?? false) === true, 'duplicate invoice.paid is idempotent');

// Webhook: expired after paid must NOT cancel paid order
$invoiceStatus = 'EXPIRED';
$expRaw = json_encode(['type' => 'invoice.expired', 'data' => ['invoice_id' => 'inv_wc_1', 'store_id' => 'store_wc']], JSON_THROW_ON_ERROR);
$gw->process_webhook_request($expRaw, Webhook::signPayload($expRaw, $secret, $now), $now);
$assert($order->status === 'completed', 'paid order stays completed');

echo "PASS: WooCommerce plugin test suite\n";
