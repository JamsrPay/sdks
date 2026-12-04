<?php

declare(strict_types=1);

if (!defined('ABSPATH')) {
    define('ABSPATH', __DIR__ . '/');
}

$GLOBALS['edd_options'] = [
    'jamsrpay_api_key' => 'apisec_test_edd_secret',
    'jamsrpay_webhook_secret' => 'whsec_test_edd_secret',
];
$GLOBALS['edd_payments'] = [];
$GLOBALS['edd_next_id'] = 500;
$GLOBALS['edd_cart_cleared'] = false;

function edd_get_option(string $key, mixed $default = ''): mixed { return $GLOBALS['edd_options'][$key] ?? $default; }
function edd_get_currency(): string { return 'USD'; }
function edd_clear_errors(): void {}
function edd_set_error(string $code, string $msg): void {}
function edd_get_success_page_uri(): string { return 'https://edd.example/confirmation'; }
function edd_empty_cart(): void { $GLOBALS['edd_cart_cleared'] = true; }
function add_filter(string $h, callable|array $c): void {}
function add_action(string $h, callable|array|string $c): void {}

function edd_insert_payment(array $data): int
{
    $id = ++$GLOBALS['edd_next_id'];
    $GLOBALS['edd_payments'][$id] = [
        'id' => $id,
        'price' => $data['price'],
        'currency' => $data['currency'],
        'status' => $data['status'],
        'tx_id' => null,
        'meta' => [],
        'notes' => [],
    ];
    return $id;
}
function edd_get_payment(int $id): ?array { return $GLOBALS['edd_payments'][$id] ?? null; }
function edd_get_payment_meta(int $id, string $key, bool $single = true): mixed { return $GLOBALS['edd_payments'][$id]['meta'][$key] ?? ''; }
function edd_update_payment_meta(int $id, string $key, mixed $val): void { $GLOBALS['edd_payments'][$id]['meta'][$key] = $val; }
function edd_insert_payment_note(int $id, string $note): void { $GLOBALS['edd_payments'][$id]['notes'][] = $note; }
function edd_update_payment_status(int $id, string $status): void { $GLOBALS['edd_payments'][$id]['status'] = $status; }
function edd_get_payment_status(int $id): string { return (string) ($GLOBALS['edd_payments'][$id]['status'] ?? ''); }
function edd_get_payment_amount(int $id): string { return (string) ($GLOBALS['edd_payments'][$id]['price'] ?? '0'); }
function edd_get_payment_currency_code(int $id): string { return (string) ($GLOBALS['edd_payments'][$id]['currency'] ?? 'USD'); }
function edd_set_payment_transaction_id(int $id, string $txId): void { $GLOBALS['edd_payments'][$id]['tx_id'] = $txId; }

require_once __DIR__ . '/../jamsrpay-edd/includes/bootstrap.php';
require_once dirname(__DIR__, 2) . '/_shared/php/tests/MockTransport.php';
require_once __DIR__ . '/../jamsrpay-edd/includes/gateway.php';

use JamsrPay\Http\HttpRequest;
use JamsrPay\Http\HttpResponse;
use JamsrPay\JamsrPayClient;
use JamsrPay\Webhooks\Webhook;
use JamsrPayPluginCore\Tests\MockTransport;

$assert = static function (bool $cond, string $msg): void {
    if (!$cond) {
        fwrite(STDERR, "FAIL (EDD): {$msg}\n");
        exit(1);
    }
};

$transport = new MockTransport(static function (HttpRequest $req): HttpResponse {
    if ($req->method === 'POST' && str_ends_with($req->url, '/v1/payment-intents')) {
        return new HttpResponse(201, [], json_encode([
            'id' => 'pay_edd_1',
            'store_id' => 'store_edd',
            'pricing_currency' => 'USD',
            'status' => 'AWAITING_PAYMENT',
            'checkout_url' => 'https://pay-sandbox.jamsrpay.cloud/p/pay_edd_1',
        ], JSON_THROW_ON_ERROR));
    }
    if ($req->method === 'GET' && str_ends_with($req->url, '/v1/invoices/inv_edd_1')) {
        return new HttpResponse(200, [], json_encode([
            'id' => 'inv_edd_1',
            'store_id' => 'store_edd',
            'status' => 'PAID',
            'asset_id' => 'USDC',
            'network_id' => 'SOL_MAINNET',
            'checkout_url' => 'https://pay-sandbox.jamsrpay.cloud/p/pay_edd_1',
            'amounts' => [
                'pricing' => ['currency' => 'USD', 'decimals' => 2, 'atomic' => '2500', 'formatted' => '25', 'display' => '25 USD'],
            ],
            'payment_intent' => ['id' => 'pay_edd_1', 'external_id' => '501'],
            'transactions' => [],
        ], JSON_THROW_ON_ERROR));
    }
    return new HttpResponse(404, [], '{}');
});

$client = new JamsrPayClient('apisec_test_edd_secret', [], $transport);
$res = JamsrPay_EDD_Gateway::process_checkout([
    'price' => '25.00',
    'user_email' => 'buyer@example.com',
    'purchase_key' => 'edd_key_1',
], $client);
$assert($res['ok'] && $res['payment_id'] === 501 && $GLOBALS['edd_cart_cleared'], 'EDD checkout created payment');

$now = 1764768000;
$raw = json_encode(['type' => 'invoice.paid', 'data' => ['invoice_id' => 'inv_edd_1', 'store_id' => 'store_edd', 'status' => 'PAID']], JSON_THROW_ON_ERROR);
$sig = Webhook::signPayload($raw, 'whsec_test_edd_secret', $now);
$wh = JamsrPay_EDD_Gateway::handle_webhook_request($raw, $sig, $client, $now);
$assert($wh['status'] === 200 && edd_get_payment_status(501) === 'publish', 'EDD webhook published payment');

$replay = JamsrPay_EDD_Gateway::handle_webhook_request($raw, $sig, $client, $now);
$assert(($replay['body']['idempotent'] ?? false) === true, 'EDD webhook idempotent');

echo "PASS: EDD plugin test suite\n";
