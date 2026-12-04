<?php

declare(strict_types=1);

namespace Illuminate\Routing { class Controller {} }
namespace Illuminate\Http {
    class HeaderBag { public function all(): array { return []; } }
    class Request { public HeaderBag $headers; public function __construct() { $this->headers = new HeaderBag(); } public function getContent(): string { return ''; } }
}
namespace Illuminate\Support { class ServiceProvider {} }
namespace Illuminate\Support\Facades { class Route { public static function group(array $a, callable $c): void {} public static function post(string $u, array $a): self { return new self(); } public static function get(string $u, array $a): self { return new self(); } public function name(string $n): void {} } }
namespace Webkul\Payment\Payment { abstract class Payment { protected $code; public function getConfigData(string $k): mixed { return null; } public function getCart(): ?object { return null; } } }
namespace Webkul\Checkout\Facades {
    class Cart {
        public static function getCart(): object { return (object) ['id' => 11, 'cart_currency_code' => 'USD']; }
        public static function prepareDataForOrder(): array { return []; }
        public static function deActivateCart(): void {}
    }
}
namespace Webkul\Sales\Repositories {
    class OrderRepository {
        public object $order;
        public function __construct(object $o) { $this->order = $o; }
        public function create(array $d): object { return $this->order; }
        public function find(int $id): ?object { return $id === 401 ? $this->order : null; }
        public function update(array $d, int $id): void { $this->order->status = $d['status']; }
        public function cancel(int $id): void { $this->order->status = 'canceled'; }
    }
    class InvoiceRepository {
        public array $created = [];
        public function create(array $d): void { $this->created[] = $d; }
    }
}

namespace {
    function core(): object
    {
        return new class {
            public function getConfigData(string $k): string
            {
                return str_ends_with($k, 'webhook_secret') ? 'whsec_test_bag' : (str_ends_with($k, 'api_key') ? 'apisec_test_bag' : '');
            }
        };
    }
    function route(string $name, array $params = []): string { return 'https://bagisto.example/' . $name; }
    function session(): object { return new class { public function flash(string $k, mixed $v): void {} }; }
    function redirect(): object {
        return new class {
            public string $awayUrl = '';
            public function away(string $u): self { $this->awayUrl = $u; return $this; }
            public function route(string $r): self { return $this; }
        };
    }

    require_once dirname(__DIR__, 2) . '/_shared/php/src/SdkBootstrap.php';
    \JamsrPayPluginCore\SdkBootstrap::register(dirname(__DIR__));
    require_once dirname(__DIR__, 2) . '/_shared/php/tests/MockTransport.php';
    require_once __DIR__ . '/../src/Payment/JamsrPayPayment.php';
    require_once __DIR__ . '/../src/Http/Controllers/JamsrPayController.php';

    use JamsrPay\Bagisto\Http\Controllers\JamsrPayController;
    use JamsrPay\Http\HttpRequest;
    use JamsrPay\Http\HttpResponse;
    use JamsrPay\JamsrPayClient;
    use JamsrPay\Webhooks\Webhook;
    use JamsrPayPluginCore\Tests\MockTransport;
    use Webkul\Sales\Repositories\InvoiceRepository;
    use Webkul\Sales\Repositories\OrderRepository;

    $assert = static function (bool $cond, string $msg): void {
        if (!$cond) { fwrite(STDERR, "FAIL (Bagisto): {$msg}\n"); exit(1); }
    };

    $order = new class {
        public int $id = 401;
        public string $increment_id = 'BAG-401';
        public float $grand_total = 32.00;
        public string $order_currency_code = 'USD';
        public string $status = 'pending';
        public bool $invoiced = false;
        public array $items;
        public function __construct() { $this->items = [(object) ['id' => 1, 'qty_to_invoice' => 1]]; }
        public function canInvoice(): bool { return !$this->invoiced; }
        public function canCancel(): bool { return $this->status === 'pending'; }
    };

    $orderRepo = new OrderRepository($order);
    $invRepo = new InvoiceRepository();

    $transport = new MockTransport(static function (HttpRequest $req): HttpResponse {
        if ($req->method === 'POST' && str_ends_with($req->url, '/v1/payment-intents')) {
            return new HttpResponse(201, [], json_encode([
                'id' => 'pay_bag_1', 'store_id' => 'store_bag', 'pricing_currency' => 'USD',
                'status' => 'AWAITING_PAYMENT', 'checkout_url' => 'https://pay-sandbox.jamsrpay.cloud/p/pay_bag_1',
            ], JSON_THROW_ON_ERROR));
        }
        if ($req->method === 'GET' && str_ends_with($req->url, '/v1/invoices/inv_bag_1')) {
            return new HttpResponse(200, [], json_encode([
                'id' => 'inv_bag_1', 'store_id' => 'store_bag', 'status' => 'PAID',
                'asset_id' => 'USDT', 'network_id' => 'BSC_MAINNET',
                'checkout_url' => 'https://pay-sandbox.jamsrpay.cloud/p/pay_bag_1',
                'amounts' => ['pricing' => ['currency' => 'USD', 'decimals' => 2, 'atomic' => '3200', 'formatted' => '32', 'display' => '32 USD']],
                'payment_intent' => ['id' => 'pay_bag_1', 'external_id' => '401'],
                'transactions' => [],
            ], JSON_THROW_ON_ERROR));
        }
        return new HttpResponse(404, [], '{}');
    });

    $client = new JamsrPayClient('apisec_test_bag', [], $transport);
    $ctrl = new JamsrPayController($orderRepo, $invRepo, $client);
    $redir = $ctrl->redirect();
    $assert($redir->awayUrl === 'https://pay-sandbox.jamsrpay.cloud/p/pay_bag_1', 'Bagisto redirect targets checkout_url');

    $now = 1764768000;
    $raw = json_encode(['type' => 'invoice.paid', 'data' => ['invoice_id' => 'inv_bag_1', 'store_id' => 'store_bag', 'status' => 'PAID']], JSON_THROW_ON_ERROR);
    $sig = Webhook::signPayload($raw, 'whsec_test_bag', $now);
    $res = $ctrl->handleWebhook($raw, ['Webhook-Signature' => $sig], $now);
    $assert($res['status'] === 200 && count($invRepo->created) === 1 && $order->status === 'processing', 'Bagisto created invoice and updated order');

    echo "PASS: Bagisto plugin test suite\n";
}
