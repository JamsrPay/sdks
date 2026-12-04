<?php

declare(strict_types=1);

namespace Opencart\System\Engine {
    class Controller { public array $registry = []; public function __get(string $k): mixed { return $this->registry[$k] ?? null; } }
    class Model { public array $registry = []; public function __get(string $k): mixed { return $this->registry[$k] ?? null; } }
}

namespace {
    require_once dirname(__DIR__, 2) . '/_shared/php/src/SdkBootstrap.php';
    \JamsrPayPluginCore\SdkBootstrap::register(dirname(__DIR__));
    require_once dirname(__DIR__, 2) . '/_shared/php/tests/MockTransport.php';
    require_once __DIR__ . '/../jamsrpay/catalog/controller/payment/jamsrpay.php';
    require_once __DIR__ . '/../jamsrpay/catalog/model/payment/jamsrpay.php';

    use JamsrPay\Http\HttpRequest;
    use JamsrPay\Http\HttpResponse;
    use JamsrPay\JamsrPayClient;
    use JamsrPay\Webhooks\Webhook;
    use JamsrPayPluginCore\Tests\MockTransport;
    use Opencart\Catalog\Controller\Extension\Jamsrpay\Payment\Jamsrpay as CatalogController;

    $assert = static function (bool $cond, string $msg): void {
        if (!$cond) { fwrite(STDERR, "FAIL (OpenCart): {$msg}\n"); exit(1); }
    };

    $orderModel = new class {
        public array $order = ['order_id' => 300, 'total' => 45.0, 'currency_code' => 'USD', 'currency_value' => 1.0, 'order_status_id' => 1];
        public array $history = [];
        public function getOrder(int $id): ?array { return $id === 300 ? $this->order : null; }
        public function addHistory(int $id, int $statusId, string $comment, bool $notify = false): void
        {
            $this->order['order_status_id'] = $statusId;
            $this->history[] = [$statusId, $comment];
        }
    };

    $cfg = new class {
        public function get(string $k): mixed
        {
            return match ($k) {
                'payment_jamsrpay_api_key' => 'apisec_test_oc',
                'payment_jamsrpay_webhook_secret' => 'whsec_test_oc',
                'payment_jamsrpay_pending_status_id' => 1,
                'payment_jamsrpay_paid_status_id' => 2,
                'payment_jamsrpay_failed_status_id' => 7,
                'config_language' => 'en-gb',
                default => '',
            };
        }
    };

    $resp = new class {
        public string $output = '';
        public function addHeader(string $h): void {}
        public function setOutput(string $o): void { $this->output = $o; }
    };

    $transport = new MockTransport(static function (HttpRequest $req): HttpResponse {
        if ($req->method === 'POST' && str_ends_with($req->url, '/v1/payment-intents')) {
            return new HttpResponse(201, [], json_encode([
                'id' => 'pay_oc_1', 'store_id' => 'store_oc', 'pricing_currency' => 'USD',
                'status' => 'AWAITING_PAYMENT', 'checkout_url' => 'https://pay-sandbox.jamsrpay.cloud/p/pay_oc_1',
            ], JSON_THROW_ON_ERROR));
        }
        if ($req->method === 'GET' && str_ends_with($req->url, '/v1/invoices/inv_oc_1')) {
            return new HttpResponse(200, [], json_encode([
                'id' => 'inv_oc_1', 'store_id' => 'store_oc', 'status' => 'PAID',
                'asset_id' => 'USDT', 'network_id' => 'TRON_MAINNET',
                'checkout_url' => 'https://pay-sandbox.jamsrpay.cloud/p/pay_oc_1',
                'amounts' => ['pricing' => ['currency' => 'USD', 'decimals' => 2, 'atomic' => '4500', 'formatted' => '45', 'display' => '45 USD']],
                'payment_intent' => ['id' => 'pay_oc_1', 'external_id' => '300'],
                'transactions' => [],
            ], JSON_THROW_ON_ERROR));
        }
        return new HttpResponse(404, [], '{}');
    });

    $ctrl = new CatalogController();
    $ctrl->registry = [
        'load' => new class { public function language(string $p): void {} public function model(string $p): void {} },
        'session' => (object) ['data' => ['order_id' => 300]],
        'config' => $cfg,
        'url' => new class { public function link(string $r, string $a = '', bool $s = false): string { return 'https://oc.example/' . $r; } },
        'model_checkout_order' => $orderModel,
        'response' => $resp,
    ];
    $ctrl->setClientOverride(new JamsrPayClient('apisec_test_oc', [], $transport));
    $ctrl->confirm();
    $json = json_decode($resp->output, true, 512, JSON_THROW_ON_ERROR);
    $assert(($json['redirect'] ?? '') === 'https://pay-sandbox.jamsrpay.cloud/p/pay_oc_1', 'confirm returns redirect url');

    $now = 1764768000;
    $raw = json_encode(['type' => 'invoice.paid', 'data' => ['invoice_id' => 'inv_oc_1', 'store_id' => 'store_oc', 'status' => 'PAID']], JSON_THROW_ON_ERROR);
    $sig = Webhook::signPayload($raw, 'whsec_test_oc', $now);
    $res = $ctrl->handleWebhook($raw, ['Webhook-Signature' => $sig], $now);
    $assert($res['status'] === 200 && $orderModel->order['order_status_id'] === 2, 'OpenCart paid status updated');

    echo "PASS: OpenCart plugin test suite\n";
}
