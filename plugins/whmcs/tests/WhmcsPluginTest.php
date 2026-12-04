<?php

declare(strict_types=1);

define('WHMCS', true);
define('JAMSRPAY_WHMCS_TEST_MODE', true);

$GLOBALS['whmcs_seen_tx'] = [];
$GLOBALS['whmcs_payments'] = [];
$GLOBALS['whmcs_logs'] = [];

function checkCbInvoiceID(int $invoiceId, string $gateway): int
{
    return $invoiceId;
}

function checkCbTransID(string $txId): void
{
    if (isset($GLOBALS['whmcs_seen_tx'][$txId])) {
        throw new \RuntimeException('Duplicate transaction blocked: ' . $txId);
    }
}

function logTransaction(string $name, mixed $data, string $result): void
{
    $GLOBALS['whmcs_logs'][] = [$name, $result];
}

function addInvoicePayment(int $invoiceId, string $transId, float $amount, float $fees, string $gateway): void
{
    $GLOBALS['whmcs_seen_tx'][$transId] = true;
    $GLOBALS['whmcs_payments'][] = [$invoiceId, $transId, $amount, $gateway];
}

require_once __DIR__ . '/../modules/gateways/jamsrpay.php';
require_once __DIR__ . '/../modules/gateways/callback/jamsrpay.php';
require_once dirname(__DIR__, 2) . '/_shared/php/tests/MockTransport.php';

use JamsrPay\Http\HttpRequest;
use JamsrPay\Http\HttpResponse;
use JamsrPay\JamsrPayClient;
use JamsrPay\Webhooks\Webhook;
use JamsrPayPluginCore\Tests\MockTransport;

$assert = static function (bool $cond, string $msg): void {
    if (!$cond) {
        fwrite(STDERR, "FAIL (WHMCS): {$msg}\n");
        exit(1);
    }
};

$cfg = jamsrpay_config();
$meta = jamsrpay_MetaData();
$assert($meta['APIVersion'] === '1.1' && isset($cfg['apiKey'], $cfg['webhookSecret']), 'metadata and config valid');

$transport = new MockTransport(static function (HttpRequest $req): HttpResponse {
    if ($req->method === 'POST' && str_ends_with($req->url, '/v1/payment-intents')) {
        return new HttpResponse(201, [], json_encode([
            'id' => 'pay_whmcs_1',
            'store_id' => 'store_whmcs',
            'pricing_currency' => 'USD',
            'status' => 'AWAITING_PAYMENT',
            'checkout_url' => 'https://pay-sandbox.jamsrpay.cloud/p/pay_whmcs_1',
        ], JSON_THROW_ON_ERROR));
    }
    if ($req->method === 'GET' && str_ends_with($req->url, '/v1/invoices/inv_whmcs_1')) {
        return new HttpResponse(200, [], json_encode([
            'id' => 'inv_whmcs_1',
            'store_id' => 'store_whmcs',
            'status' => 'PAID',
            'asset_id' => 'USDT',
            'network_id' => 'TRON_MAINNET',
            'checkout_url' => 'https://pay-sandbox.jamsrpay.cloud/p/pay_whmcs_1',
            'amounts' => [
                'pricing' => ['currency' => 'USD', 'decimals' => 2, 'atomic' => '1999', 'formatted' => '19.99', 'display' => '19.99 USD'],
            ],
            'payment_intent' => ['id' => 'pay_whmcs_1', 'external_id' => '8801'],
            'transactions' => [],
        ], JSON_THROW_ON_ERROR));
    }
    return new HttpResponse(404, [], '{}');
});

$gwParams = [
    'name' => 'JamsrPay',
    'apiKey' => 'apisec_test_whmcs_key',
    'webhookSecret' => 'whsec_test_whmcs_secret',
];
$client = new JamsrPayClient('apisec_test_whmcs_key', [], $transport);

$html = jamsrpay_link([
    'invoiceid' => '8801',
    'amount' => '19.99',
    'currency' => 'USD',
    'returnurl' => 'https://billing.example/viewinvoice.php?id=8801',
    'companyname' => 'Acme Hosting',
    'langpaynow' => 'Pay Now',
] + $gwParams, $client);
$assert(str_contains($html, 'https://pay-sandbox.jamsrpay.cloud/p/pay_whmcs_1'), 'link HTML embeds checkout_url');

$now = 1764768000;
$raw = json_encode(['type' => 'invoice.paid', 'data' => ['invoice_id' => 'inv_whmcs_1', 'store_id' => 'store_whmcs', 'status' => 'PAID']], JSON_THROW_ON_ERROR);
$sig = Webhook::signPayload($raw, 'whsec_test_whmcs_secret', $now);

$lookup = static fn(int $id): array => ['amount' => '19.99', 'currency' => 'USD'];
$res = jamsrpay_process_whmcs_callback($raw, ['Webhook-Signature' => $sig], $gwParams, $client, $lookup, $now);
$assert($res['status'] === 200 && count($GLOBALS['whmcs_payments']) === 1, 'WHMCS credited invoice payment');

// Mismatched invoice total rejects
$badTotal = jamsrpay_process_whmcs_callback($raw, ['Webhook-Signature' => $sig], $gwParams, $client, static fn(int $id): array => ['amount' => '59.99', 'currency' => 'USD'], $now);
$assert($badTotal['status'] === 400, 'underpaid WHMCS invoice rejected');

echo "PASS: WHMCS plugin test suite\n";
