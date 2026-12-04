<?php

declare(strict_types=1);

namespace FOSSBilling {
    interface InjectionAwareInterface
    {
        public function setDi(\Pimple\Container $di): void;
        public function getDi(): ?\Pimple\Container;
    }
}

namespace Pimple {
    class Container {}
}

namespace {
    class Payment_Exception extends \RuntimeException {}

    require_once dirname(__DIR__, 2) . '/_shared/php/src/SdkBootstrap.php';
    \JamsrPayPluginCore\SdkBootstrap::register(dirname(__DIR__));
    require_once dirname(__DIR__, 2) . '/_shared/php/tests/MockTransport.php';
    require_once __DIR__ . '/../JamsrPay.php';

    use JamsrPay\Http\HttpRequest;
    use JamsrPay\Http\HttpResponse;
    use JamsrPay\JamsrPayClient;
    use JamsrPay\Webhooks\Webhook;
    use JamsrPayPluginCore\Tests\MockTransport;

    $assert = static function (bool $cond, string $msg): void {
        if (!$cond) { fwrite(STDERR, "FAIL (FOSSBilling): {$msg}\n"); exit(1); }
    };

    $cfg = Payment_Adapter_JamsrPay::getConfig();
    $assert($cfg['supports_one_time_payments'] && isset($cfg['form']['api_key'], $cfg['form']['webhook_secret']), 'config valid');

    $transport = new MockTransport(static function (HttpRequest $req): HttpResponse {
        if ($req->method === 'POST' && str_ends_with($req->url, '/v1/payment-intents')) {
            return new HttpResponse(201, [], json_encode([
                'id' => 'pay_fb_1',
                'store_id' => 'store_fb',
                'pricing_currency' => 'USD',
                'status' => 'AWAITING_PAYMENT',
                'checkout_url' => 'https://pay-sandbox.jamsrpay.cloud/p/pay_fb_1',
            ], JSON_THROW_ON_ERROR));
        }
        if ($req->method === 'GET' && str_ends_with($req->url, '/v1/invoices/inv_fb_1')) {
            return new HttpResponse(200, [], json_encode([
                'id' => 'inv_fb_1',
                'store_id' => 'store_fb',
                'status' => 'PAID',
                'asset_id' => 'USDT',
                'network_id' => 'TRON_MAINNET',
                'checkout_url' => 'https://pay-sandbox.jamsrpay.cloud/p/pay_fb_1',
                'amounts' => ['pricing' => ['currency' => 'USD', 'decimals' => 2, 'atomic' => '3500', 'formatted' => '35', 'display' => '35 USD']],
                'payment_intent' => ['id' => 'pay_fb_1', 'external_id' => '700'],
                'transactions' => [],
            ], JSON_THROW_ON_ERROR));
        }
        return new HttpResponse(404, [], '{}');
    });

    $apiAdmin = new class {
        public array $invoice = ['id' => 700, 'serie_nr' => 'INV-700', 'total' => '35.00', 'currency' => 'USD', 'status' => 'unpaid'];
        public array $txUpdates = [];
        public function invoice_get(array $q): array { return $this->invoice; }
        public function invoice_transaction_update(array $data): void { $this->txUpdates[] = $data; }
        public function invoice_mark_as_paid(array $data): void { $this->invoice['status'] = 'paid'; }
    };

    $client = new JamsrPayClient('apisec_test_fb', [], $transport);
    $adapter = new Payment_Adapter_JamsrPay([
        'api_key' => 'apisec_test_fb',
        'webhook_secret' => 'whsec_test_fb',
        'return_url' => 'https://fb.example/invoice/700',
    ], $client);

    $html = $adapter->getHtml($apiAdmin, 700, null);
    $assert(str_contains($html, 'https://pay-sandbox.jamsrpay.cloud/p/pay_fb_1'), 'getHtml renders checkout url');

    $now = 1764768000;
    $raw = json_encode(['type' => 'invoice.paid', 'data' => ['invoice_id' => 'inv_fb_1', 'store_id' => 'store_fb', 'status' => 'PAID']], JSON_THROW_ON_ERROR);
    $sig = Webhook::signPayload($raw, 'whsec_test_fb', $now);
    $res = $adapter->processTransaction($apiAdmin, 1, [
        'http_raw_post_data' => $raw,
        'server' => ['HTTP_WEBHOOK_SIGNATURE' => $sig],
        'now_timestamp' => $now,
    ], 1);
    $assert($res['status'] === 'processed' && $apiAdmin->invoice['status'] === 'paid', 'FOSSBilling paid invoice');

    echo "PASS: FOSSBilling plugin test suite\n";
}
