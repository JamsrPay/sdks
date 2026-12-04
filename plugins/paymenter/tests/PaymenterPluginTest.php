<?php

declare(strict_types=1);

namespace App\Classes\Extension {
    class GatewayExtension
    {
        public array $config = [];
        public function __construct(array $config = []) { $this->config = $config; }
    }
}

namespace App\Helpers {
    class ExtensionHelper
    {
        public static array $payments = [];
        public static function addPayment(int $invoiceId, string $gateway, float $amount, ?float $fee, string $txId): void
        {
            foreach (self::$payments as $p) {
                if ($p[0] === $invoiceId && $p[3] === $txId) {
                    return;
                }
            }
            self::$payments[] = [$invoiceId, $gateway, $amount, $txId];
        }
    }
}

namespace Illuminate\Http {
    class HeaderBag { public function all(): array { return []; } }
    class Request {
        public HeaderBag $headers;
        public function __construct() { $this->headers = new HeaderBag(); }
        public function getContent(): string { return ''; }
    }
}

namespace {
    require_once dirname(__DIR__, 2) . '/_shared/php/src/SdkBootstrap.php';
    \JamsrPayPluginCore\SdkBootstrap::register(dirname(__DIR__));
    require_once dirname(__DIR__, 2) . '/_shared/php/tests/MockTransport.php';
    require_once __DIR__ . '/../src/JamsrPayExtension.php';

    use App\Helpers\ExtensionHelper;
    use JamsrPay\Http\HttpRequest;
    use JamsrPay\Http\HttpResponse;
    use JamsrPay\JamsrPayClient;
    use JamsrPay\Webhooks\Webhook;
    use JamsrPayPluginCore\Tests\MockTransport;
    use Paymenter\Extensions\Gateways\JamsrPay\JamsrPayExtension;

    $assert = static function (bool $cond, string $msg): void {
        if (!$cond) { fwrite(STDERR, "FAIL (Paymenter): {$msg}\n"); exit(1); }
    };

    $transport = new MockTransport(static function (HttpRequest $req): HttpResponse {
        if ($req->method === 'POST' && str_ends_with($req->url, '/v1/payment-intents')) {
            return new HttpResponse(201, [], json_encode([
                'id' => 'pay_pmt_1',
                'store_id' => 'store_pmt',
                'pricing_currency' => 'EUR',
                'status' => 'AWAITING_PAYMENT',
                'checkout_url' => 'https://pay-sandbox.jamsrpay.cloud/p/pay_pmt_1',
            ], JSON_THROW_ON_ERROR));
        }
        if ($req->method === 'GET' && str_ends_with($req->url, '/v1/invoices/inv_pmt_1')) {
            return new HttpResponse(200, [], json_encode([
                'id' => 'inv_pmt_1',
                'store_id' => 'store_pmt',
                'status' => 'PAID',
                'asset_id' => 'EURC',
                'network_id' => 'ETH_MAINNET',
                'checkout_url' => 'https://pay-sandbox.jamsrpay.cloud/p/pay_pmt_1',
                'amounts' => ['pricing' => ['currency' => 'EUR', 'decimals' => 2, 'atomic' => '1500', 'formatted' => '15', 'display' => '15 EUR']],
                'payment_intent' => ['id' => 'pay_pmt_1', 'external_id' => '42'],
                'transactions' => [],
            ], JSON_THROW_ON_ERROR));
        }
        return new HttpResponse(404, [], '{}');
    });

    $client = new JamsrPayClient('apisec_test_pmt', [], $transport);
    $ext = new JamsrPayExtension(['api_key' => 'apisec_test_pmt', 'webhook_secret' => 'whsec_test_pmt'], $client);
    $inv = (object) ['id' => 42, 'currency_code' => 'EUR', 'remaining' => '15.00'];
    $url = $ext->pay($inv, '15.00');
    $assert($url === 'https://pay-sandbox.jamsrpay.cloud/p/pay_pmt_1', 'pay returns checkout_url');

    $now = 1764768000;
    $raw = json_encode(['type' => 'invoice.paid', 'data' => ['invoice_id' => 'inv_pmt_1', 'store_id' => 'store_pmt', 'status' => 'PAID']], JSON_THROW_ON_ERROR);
    $sig = Webhook::signPayload($raw, 'whsec_test_pmt', $now);
    $res = $ext->handleWebhook($raw, ['Webhook-Signature' => $sig], static fn(string $id) => $id === '42' ? $inv : null, $now);
    $assert($res['status'] === 200 && count(ExtensionHelper::$payments) === 1, 'Paymenter recorded payment');

    echo "PASS: Paymenter plugin test suite\n";
}
