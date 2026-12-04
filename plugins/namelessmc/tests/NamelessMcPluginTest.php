<?php

declare(strict_types=1);

class TemplateBase {}
class Customer {}
class Payment {
    public const COMPLETED = 'COMPLETED';
    public const PENDING = 'PENDING';
    public const DENIED = 'DENIED';
}
class StoreConfig {
    public static array $cfg = [
        'jamsrpay/api_key' => 'apisec_test_nmc',
        'jamsrpay/webhook_secret' => 'whsec_test_nmc',
    ];
    public static function get(string $k): string { return (string) (self::$cfg[$k] ?? ''); }
    public static function set(string $k, string $v): void { self::$cfg[$k] = $v; }
}
class Order {
    public function data(): object { return (object) ['id' => 305]; }
    public function getAmount(): object {
        return new class {
            public function getCurrency(): string { return 'USD'; }
            public function getTotalCents(): int { return 1299; }
        };
    }
}
abstract class GatewayBase {
    public array $recordedEvents = [];
    public function __construct(string $n, string $a, string $gv, string $sv, string $s) {}
    public function getId(): int { return 7; }
    public function getReturnURL(): string { return 'https://mc.example/store/return'; }
    public function handlePaymentEvent(string $type, array $data): void {
        $this->recordedEvents[] = [$type, $data];
    }
}

require_once dirname(__DIR__, 2) . '/_shared/php/src/SdkBootstrap.php';
\JamsrPayPluginCore\SdkBootstrap::register(dirname(__DIR__));
require_once dirname(__DIR__, 2) . '/_shared/php/tests/MockTransport.php';
require_once __DIR__ . '/../JamsrPay/gateway.php';

use JamsrPay\Http\HttpRequest;
use JamsrPay\Http\HttpResponse;
use JamsrPay\JamsrPayClient;
use JamsrPay\Webhooks\Webhook;
use JamsrPayPluginCore\Tests\MockTransport;

$assert = static function (bool $cond, string $msg): void {
    if (!$cond) { fwrite(STDERR, "FAIL (NamelessMC): {$msg}\n"); exit(1); }
};

$transport = new MockTransport(static function (HttpRequest $req): HttpResponse {
    if ($req->method === 'POST' && str_ends_with($req->url, '/v1/payment-intents')) {
        return new HttpResponse(201, [], json_encode([
            'id' => 'pay_nmc_1',
            'store_id' => 'store_nmc',
            'pricing_currency' => 'USD',
            'status' => 'AWAITING_PAYMENT',
            'checkout_url' => 'https://pay-sandbox.jamsrpay.cloud/p/pay_nmc_1',
        ], JSON_THROW_ON_ERROR));
    }
    if ($req->method === 'GET' && str_ends_with($req->url, '/v1/invoices/inv_nmc_1')) {
        return new HttpResponse(200, [], json_encode([
            'id' => 'inv_nmc_1',
            'store_id' => 'store_nmc',
            'status' => 'PAID',
            'asset_id' => 'SOL',
            'network_id' => 'SOL_MAINNET',
            'checkout_url' => 'https://pay-sandbox.jamsrpay.cloud/p/pay_nmc_1',
            'amounts' => ['pricing' => ['currency' => 'USD', 'decimals' => 2, 'atomic' => '1299', 'formatted' => '12.99', 'display' => '12.99 USD']],
            'payment_intent' => ['id' => 'pay_nmc_1', 'external_id' => '305'],
            'transactions' => [],
        ], JSON_THROW_ON_ERROR));
    }
    return new HttpResponse(404, [], '{}');
});

$client = new JamsrPayClient('apisec_test_nmc', [], $transport);
$gw = new JamsrPay_Gateway($client);
$gw->processOrder(new Order());

$now = 1764768000;
$raw = json_encode(['type' => 'invoice.paid', 'data' => ['invoice_id' => 'inv_nmc_1', 'store_id' => 'store_nmc', 'status' => 'PAID']], JSON_THROW_ON_ERROR);
$sig = Webhook::signPayload($raw, 'whsec_test_nmc', $now);
$res = $gw->handleWebhookPayload($raw, ['Webhook-Signature' => $sig], static fn(int $id): array => ['amount' => '12.99', 'currency' => 'USD'], $now);
$assert($res['status'] === 200 && count($gw->recordedEvents) === 1 && $gw->recordedEvents[0][0] === 'COMPLETED', 'NamelessMC completed payment');

echo "PASS: NamelessMC plugin test suite\n";
