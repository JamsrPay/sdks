<?php

declare(strict_types=1);

namespace XF\Entity {
    class PaymentProfile { public array $options = []; }
    class PurchaseRequest { public string $request_key = 'xf_req_1'; public string $cost_amount = '15.00'; public string $cost_currency = 'USD'; }
}
namespace XF\Http {
    class Request { public function getInputForLogs(): string { return ''; } }
}
namespace XF\Mvc {
    class Controller { public string $redirectedTo = ''; public function redirect(string $url, string $msg = ''): string { $this->redirectedTo = $url; return $url; } }
}
namespace XF\Purchasable {
    use XF\Entity\PaymentProfile;
    class Purchase { public PaymentProfile $paymentProfile; public string $cost = '15.00'; public string $currency = 'USD'; public string $returnUrl = 'https://xf.example/return'; public string $title = 'VIP Upgrade'; public string $description = 'Monthly VIP'; }
}
namespace XF\Payment {
    use XF\Entity\PaymentProfile;
    use XF\Entity\PurchaseRequest;
    class CallbackState
    {
        public const PAYMENT_RECEIVED = 1;
        public const PAYMENT_REINSTATED = 2;
        public string $requestKey = '';
        public string $transactionId = '';
        public ?string $subscriberId = null;
        public int $paymentResult = 0;
        public string $logType = '';
        public string $logMessage = '';
        public int $httpCode = 200;
        public array $logDetails = [];
        public ?PaymentProfile $profile = null;
        public ?PurchaseRequest $purchaseRequest = null;
        public ?string $_jamsrpayRawBody = null;
        public ?array $_jamsrpayHeaders = null;
        public ?int $_jamsrpayNow = null;
        public mixed $_jamsrpayReconciled = null;
        public function getPaymentProfile(): ?PaymentProfile { return $this->profile; }
        public function getPurchaseRequest(): ?PurchaseRequest { return $this->purchaseRequest; }
    }
    abstract class AbstractProvider { public function __construct(protected string $providerId) {} }
}

namespace {
    require_once dirname(__DIR__, 2) . '/_shared/php/src/SdkBootstrap.php';
    \JamsrPayPluginCore\SdkBootstrap::register(dirname(__DIR__));
    require_once dirname(__DIR__, 2) . '/_shared/php/tests/MockTransport.php';
    require_once __DIR__ . '/../upload/src/addons/JamsrPay/Gateway/Payment/JamsrPay.php';

    use JamsrPay\Gateway\Payment\JamsrPay;
    use JamsrPay\Http\HttpRequest;
    use JamsrPay\Http\HttpResponse;
    use JamsrPay\JamsrPayClient;
    use JamsrPay\Webhooks\Webhook;
    use JamsrPayPluginCore\Tests\MockTransport;
    use XF\Entity\PaymentProfile;
    use XF\Entity\PurchaseRequest;
    use XF\Http\Request;
    use XF\Mvc\Controller;
    use XF\Payment\CallbackState;
    use XF\Purchasable\Purchase;

    $assert = static function (bool $cond, string $msg): void {
        if (!$cond) { fwrite(STDERR, "FAIL (XenForo): {$msg}\n"); exit(1); }
    };

    $transport = new MockTransport(static function (HttpRequest $req): HttpResponse {
        if ($req->method === 'POST' && str_ends_with($req->url, '/v1/payment-intents')) {
            return new HttpResponse(201, [], json_encode([
                'id' => 'pay_xf_1', 'store_id' => 'store_xf', 'pricing_currency' => 'USD',
                'status' => 'AWAITING_PAYMENT', 'checkout_url' => 'https://pay-sandbox.jamsrpay.cloud/p/pay_xf_1',
            ], JSON_THROW_ON_ERROR));
        }
        if ($req->method === 'GET' && str_ends_with($req->url, '/v1/invoices/inv_xf_1')) {
            return new HttpResponse(200, [], json_encode([
                'id' => 'inv_xf_1', 'store_id' => 'store_xf', 'status' => 'PAID',
                'asset_id' => 'USDT', 'network_id' => 'POL_MAINNET',
                'checkout_url' => 'https://pay-sandbox.jamsrpay.cloud/p/pay_xf_1',
                'amounts' => ['pricing' => ['currency' => 'USD', 'decimals' => 2, 'atomic' => '1500', 'formatted' => '15', 'display' => '15 USD']],
                'payment_intent' => ['id' => 'pay_xf_1', 'external_id' => 'xf_req_1'],
                'transactions' => [],
            ], JSON_THROW_ON_ERROR));
        }
        return new HttpResponse(404, [], '{}');
    });

    $profile = new PaymentProfile();
    $profile->options = ['api_key' => 'apisec_test_xf', 'webhook_secret' => 'whsec_test_xf'];
    $client = new JamsrPayClient('apisec_test_xf', [], $transport);
    $provider = new JamsrPay('jamsrpay', $client);

    $ctrl = new Controller();
    $purchase = new Purchase();
    $purchase->paymentProfile = $profile;
    $url = $provider->initiatePayment($ctrl, new PurchaseRequest(), $purchase);
    $assert($url === 'https://pay-sandbox.jamsrpay.cloud/p/pay_xf_1', 'XenForo initiated checkout redirect');

    $now = 1764768000;
    $raw = json_encode(['type' => 'invoice.paid', 'data' => ['invoice_id' => 'inv_xf_1', 'store_id' => 'store_xf', 'status' => 'PAID']], JSON_THROW_ON_ERROR);
    $sig = Webhook::signPayload($raw, 'whsec_test_xf', $now);
    $state = $provider->setupCallback(new Request(), $raw, ['Webhook-Signature' => $sig], $now);
    $state->profile = $profile;
    $state->purchaseRequest = new PurchaseRequest();
    $assert($provider->validateCallback($state) && $provider->validateCost($state) && $state->paymentResult === CallbackState::PAYMENT_RECEIVED, 'XenForo verified webhook & cost');

    echo "PASS: XenForo 2 plugin test suite\n";
}
