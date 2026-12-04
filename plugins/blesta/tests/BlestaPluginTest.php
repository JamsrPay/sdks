<?php

declare(strict_types=1);

define('ROOTWEBDIR', dirname(__DIR__) . '/');

class NonmerchantGateway
{
    protected ?object $view = null;
    protected ?object $Input = null;
    public function loadConfig(string $path): void {}
    public function getCommonError(string $k): array { return [$k => 'error']; }
    public function makeView(string $file, string $type, string $path): object
    {
        return new class($file) {
            public array $vars = [];
            public function __construct(public string $file) {}
            public function set(string $k, mixed $v): void { $this->vars[$k] = $v; }
            public function fetch(): string { return json_encode([$this->file, $this->vars], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES); }
        };
    }
}

class Loader
{
    public static function loadComponents(object $obj, array $comps): void
    {
        $rc = new \ReflectionObject($obj);
        if ($rc->hasProperty('Input')) {
            $prop = $rc->getProperty('Input');
            $prop->setAccessible(true);
            $prop->setValue($obj, new class {
                public array $errors = [];
                public function setRules(array $r): void {}
                public function validates(array $d): bool { return true; }
                public function setErrors(array $e): void { $this->errors = $e; }
            });
        }
    }
    public static function loadHelpers(object $obj, array $h): void {}
}

class Language
{
    public static function loadLang(string $f, mixed $l, string $d): void {}
    public static function _(string $k, bool $r = false): string { return $k; }
}

require_once dirname(__DIR__, 2) . '/_shared/php/src/SdkBootstrap.php';
\JamsrPayPluginCore\SdkBootstrap::register(dirname(__DIR__));
require_once dirname(__DIR__, 2) . '/_shared/php/tests/MockTransport.php';
require_once __DIR__ . '/../jamsrpay/jamsrpay.php';

use JamsrPay\Http\HttpRequest;
use JamsrPay\Http\HttpResponse;
use JamsrPay\JamsrPayClient;
use JamsrPay\Webhooks\Webhook;
use JamsrPayPluginCore\Tests\MockTransport;

$assert = static function (bool $cond, string $msg): void {
    if (!$cond) { fwrite(STDERR, "FAIL (Blesta): {$msg}\n"); exit(1); }
};

$transport = new MockTransport(static function (HttpRequest $req): HttpResponse {
    if ($req->method === 'POST' && str_ends_with($req->url, '/v1/payment-intents')) {
        return new HttpResponse(201, [], json_encode([
            'id' => 'pay_bl_1',
            'store_id' => 'store_bl',
            'pricing_currency' => 'USD',
            'status' => 'AWAITING_PAYMENT',
            'checkout_url' => 'https://pay-sandbox.jamsrpay.cloud/p/pay_bl_1',
        ], JSON_THROW_ON_ERROR));
    }
    if ($req->method === 'GET' && str_ends_with($req->url, '/v1/invoices/inv_bl_1')) {
        return new HttpResponse(200, [], json_encode([
            'id' => 'inv_bl_1',
            'store_id' => 'store_bl',
            'status' => 'PAID',
            'asset_id' => 'BTC',
            'network_id' => 'BTC_MAINNET',
            'checkout_url' => 'https://pay-sandbox.jamsrpay.cloud/p/pay_bl_1',
            'amounts' => ['pricing' => ['currency' => 'USD', 'decimals' => 2, 'atomic' => '6000', 'formatted' => '60', 'display' => '60 USD']],
            'payment_intent' => ['id' => 'pay_bl_1', 'external_id' => 'blesta_99_12=60.00'],
            'transactions' => [],
        ], JSON_THROW_ON_ERROR));
    }
    return new HttpResponse(404, [], '{}');
});

$client = new JamsrPayClient('apisec_test_bl', [], $transport);
$gw = new Jamsrpay($client);
$gw->setMeta(['api_key' => 'apisec_test_bl', 'webhook_secret' => 'whsec_test_bl']);
$gw->setCurrency('USD');
$assert($gw->encryptableFields() === ['api_key', 'webhook_secret'], 'encryptable fields set');

$viewOut = $gw->buildProcess(
    ['client_id' => 99],
    '60.00',
    [['id' => 12, 'amount' => '60.00']],
    ['return_url' => 'https://blesta.example/return', 'description' => 'Hosting Plan']
);
$assert(str_contains($viewOut, 'https://pay-sandbox.jamsrpay.cloud/p/pay_bl_1'), 'buildProcess passes checkout_url');

$now = 1764768000;
$raw = json_encode(['type' => 'invoice.paid', 'data' => ['invoice_id' => 'inv_bl_1', 'store_id' => 'store_bl', 'status' => 'PAID']], JSON_THROW_ON_ERROR);
$sig = Webhook::signPayload($raw, 'whsec_test_bl', $now);
$val = $gw->validate([], [], $raw, ['Webhook-Signature' => $sig], $now);
$assert($val['status'] === 'approved' && $val['client_id'] === '99' && $val['invoices'][0]['id'] === 12, 'validate approves Blesta payment');

echo "PASS: Blesta plugin test suite\n";
