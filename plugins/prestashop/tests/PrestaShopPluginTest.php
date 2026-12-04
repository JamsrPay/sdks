<?php

declare(strict_types=1);

namespace {
    define('_PS_VERSION_', '8.1.0');

class Configuration
{
    public static array $values = [
        'JAMSRPAY_API_KEY' => 'apisec_test_ps',
        'JAMSRPAY_WEBHOOK_SECRET' => 'whsec_test_ps',
        'JAMSRPAY_OS_AWAITING' => 10,
        'PS_OS_PAYMENT' => 2,
        'PS_OS_CANCELED' => 6,
    ];
    public static function get(string $k, mixed $d = ''): mixed { return self::$values[$k] ?? $d; }
    public static function updateValue(string $k, mixed $v): bool { self::$values[$k] = $v; return true; }
    public static function deleteByName(string $k): bool { unset(self::$values[$k]); return true; }
}
class Language { public static function getLanguages(bool $a): array { return [['id_lang' => 1]]; } }
class Tools
{
    public static string $lastRedirect = '';
    public static function redirect(string $url): void { self::$lastRedirect = $url; }
    public static function isSubmit(string $k): bool { return false; }
    public static function getValue(string $k, string $d = ''): string { return $d; }
    public static function getAdminTokenLite(string $c): string { return 'tok'; }
}
class Validate { public static function isLoadedObject(mixed $obj): bool { return is_object($obj) && ($obj->loaded ?? true); } }
class Currency { public string $iso_code = 'USD'; public function __construct(public int $id = 1) {} }
class Customer { public string $secure_key = 'ps_sec_key'; public bool $loaded = true; public function __construct(public int $id = 5) {} }
class Cart
{
    public const BOTH = 1;
    public int $id = 44;
    public int $id_customer = 5;
    public int $id_address_delivery = 1;
    public int $id_currency = 1;
    public function getOrderTotal(bool $withTaxes, int $type): float { return 75.50; }
}
class Order
{
    public static array $orders = [];
    public int $id_currency = 1;
    public string $total_paid = '75.50';
    public int $state = 10;
    public bool $loaded = true;
    public function __construct(public int $id)
    {
        if (isset(self::$orders[$id])) {
            $o = self::$orders[$id];
            $this->total_paid = $o->total_paid;
            $this->state = $o->state;
        }
    }
    public function hasBeenPaid(): bool { return (self::$orders[$this->id]->state ?? $this->state) === 2; }
}
class OrderHistory
{
    public int $id_order = 0;
    public function changeIdOrderState(int $state, int $orderId): void { Order::$orders[$orderId]->state = $state; }
    public function addWithemail(bool $send): void {}
}
class OrderState { public int $id = 10; public string $module_name = ''; public string $color = ''; public bool $send_email = false; public bool $paid = false; public bool $hidden = false; public bool $logable = false; public array $name = []; public function add(): bool { return true; } }
class PaymentModule
{
    public string $name = '';
    public string $tab = '';
    public string $version = '';
    public string $author = '';
    public array $controllers = [];
    public int $is_eu_compatible = 0;
    public bool $currencies = true;
    public string $currencies_mode = '';
    public bool $bootstrap = true;
    public string $displayName = '';
    public string $description = '';
    public array $ps_versions_compliancy = [];
    public bool $active = true;
    public int $id = 1;
    public int $currentOrder = 900;
    public object $context;
    public function __construct()
    {
        $this->context = (object) [
            'currency' => new Currency(1),
            'cart' => new Cart(),
            'link' => new class {
                public function getModuleLink(string $m, string $c, array $p = [], bool $ssl = true): string { return "https://ps.example/module/{$m}/{$c}"; }
                public function getPageLink(string $p, bool $s = true, mixed $l = null, array $params = []): string { return 'https://ps.example/order-confirmation'; }
            },
        ];
    }
    public function l(string $s): string { return $s; }
    public function validateOrder(int $cartId, int $state, float $total, string $name, mixed $msg, array $extra, int $currId, bool $dontTouch, string $key): void
    {
        $o = new Order($this->currentOrder);
        $o->total_paid = number_format($total, 2, '.', '');
        $o->state = $state;
        Order::$orders[$this->currentOrder] = $o;
    }
}
class ModuleFrontController { public object $context; public object $module; }
}
namespace PrestaShop\PrestaShop\Core\Payment {
    class PaymentOption
    {
        public function setModuleName(string $n): self { return $this; }
        public function setCallToActionText(string $t): self { return $this; }
        public function setAction(string $a): self { return $this; }
        public function setAdditionalInformation(string $i): self { return $this; }
    }
}

namespace {
    require_once dirname(__DIR__, 2) . '/_shared/php/src/SdkBootstrap.php';
    \JamsrPayPluginCore\SdkBootstrap::register(dirname(__DIR__));
    require_once dirname(__DIR__, 2) . '/_shared/php/tests/MockTransport.php';
    require_once __DIR__ . '/../jamsrpay/jamsrpay.php';
    require_once __DIR__ . '/../jamsrpay/controllers/front/redirect.php';
    require_once __DIR__ . '/../jamsrpay/controllers/front/webhook.php';

    use JamsrPay\Http\HttpRequest;
    use JamsrPay\Http\HttpResponse;
    use JamsrPay\JamsrPayClient;
    use JamsrPay\Webhooks\Webhook;
    use JamsrPayPluginCore\Tests\MockTransport;

    $assert = static function (bool $cond, string $msg): void {
        if (!$cond) { fwrite(STDERR, "FAIL (PrestaShop): {$msg}\n"); exit(1); }
    };

    $transport = new MockTransport(static function (HttpRequest $req): HttpResponse {
        if ($req->method === 'POST' && str_ends_with($req->url, '/v1/payment-intents')) {
            return new HttpResponse(201, [], json_encode([
                'id' => 'pay_ps_1', 'store_id' => 'store_ps', 'pricing_currency' => 'USD',
                'status' => 'AWAITING_PAYMENT', 'checkout_url' => 'https://pay-sandbox.jamsrpay.cloud/p/pay_ps_1',
            ], JSON_THROW_ON_ERROR));
        }
        if ($req->method === 'GET' && str_ends_with($req->url, '/v1/invoices/inv_ps_1')) {
            return new HttpResponse(200, [], json_encode([
                'id' => 'inv_ps_1', 'store_id' => 'store_ps', 'status' => 'PAID',
                'asset_id' => 'USDT', 'network_id' => 'TRON_MAINNET',
                'checkout_url' => 'https://pay-sandbox.jamsrpay.cloud/p/pay_ps_1',
                'amounts' => ['pricing' => ['currency' => 'USD', 'decimals' => 2, 'atomic' => '7550', 'formatted' => '75.5', 'display' => '75.5 USD']],
                'payment_intent' => ['id' => 'pay_ps_1', 'external_id' => '900'],
                'transactions' => [],
            ], JSON_THROW_ON_ERROR));
        }
        return new HttpResponse(404, [], '{}');
    });

    $client = new JamsrPayClient('apisec_test_ps', [], $transport);
    $module = new Jamsrpay($client);
    $options = $module->hookPaymentOptions([]);
    $assert(count($options) === 1, 'paymentOptions available');

    $redirect = new JamsrpayRedirectModuleFrontController();
    $redirect->module = $module;
    $redirect->context = $module->context;
    $redirect->postProcess();
    $assert(Tools::$lastRedirect === 'https://pay-sandbox.jamsrpay.cloud/p/pay_ps_1', 'redirected to checkout_url');

    $webhook = new JamsrpayWebhookModuleFrontController();
    $webhook->module = $module;
    $webhook->context = $module->context;
    $now = 1764768000;
    $raw = json_encode(['type' => 'invoice.paid', 'data' => ['invoice_id' => 'inv_ps_1', 'store_id' => 'store_ps', 'status' => 'PAID']], JSON_THROW_ON_ERROR);
    $sig = Webhook::signPayload($raw, 'whsec_test_ps', $now);
    $res = $webhook->handlePayload($raw, ['Webhook-Signature' => $sig], $now);
    $assert($res['status'] === 200 && Order::$orders[900]->state === 2, 'PrestaShop marked order paid');

    echo "PASS: PrestaShop plugin test suite\n";
}
