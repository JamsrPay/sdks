<?php

declare(strict_types=1);

namespace Magento\Framework\App\Config {
    interface ScopeConfigInterface { public function getValue(string $path, string $scope = 'default', mixed $scopeCode = null): mixed; }
}
namespace Magento\Store\Model {
    class ScopeInterface { public const SCOPE_STORE = 'stores'; }
}
namespace Magento\Framework\App\Action {
    class Context {}
    abstract class Action {
        protected object $resultRedirectFactory;
        private object $req;
        public function __construct(Context $c)
        {
            $this->req = new class { public string $content = ''; public function getContent(): string { return $this->content; } };
            $this->resultRedirectFactory = new class {
                public string $redirectUrl = '';
                public function create(): object
                {
                    $self = $this;
                    return new class($self) {
                        public function __construct(private object $p) {}
                        public function setPath(string $p): self { $this->p->redirectUrl = $p; return $this; }
                        public function setUrl(string $u): self { $this->p->redirectUrl = $u; return $this; }
                    };
                }
            };
        }
        public function getRequest(): object { return $this->req; }
    }
}
namespace Magento\Framework\App {
    interface RequestInterface {}
    class InvalidRequestException extends \Exception {}
    interface CsrfAwareActionInterface {}
}
namespace Magento\Framework {
    interface UrlInterface { public function getUrl(string $route, array $params = []): string; }
}
namespace Magento\Framework\Controller\Result {
    class JsonFactory { public function create(): object { return new class { public int $code = 200; public array $data = []; public function setHttpResponseCode(int $c): void { $this->code = $c; } public function setData(array $d): void { $this->data = $d; } }; } }
}
namespace Magento\Checkout\Model {
    interface ConfigProviderInterface { public function getConfig(): array; }
    class Session { public function __construct(public ?object $order = null) {} public function getLastRealOrder(): ?object { return $this->order; } }
}
namespace Magento\Payment\Model\Method {
    class AbstractMethod {}
}
namespace Magento\Sales\Model {
    class Order {
        public const STATE_PENDING_PAYMENT = 'pending_payment';
        public const STATE_PROCESSING = 'processing';
        public const STATE_COMPLETE = 'complete';
        public string $state = 'new';
        public string $status = 'new';
        public float $due = 120.0;
        public array $comments = [];
        public object $payment;
        public function __construct() {
            $this->payment = new class {
                public array $info = [];
                public ?string $txId = null;
                public bool $captured = false;
                public function getAdditionalInformation(string $k): mixed { return $this->info[$k] ?? ''; }
                public function setAdditionalInformation(string $k, mixed $v): void { $this->info[$k] = $v; }
                public function setTransactionId(string $id): void { $this->txId = $id; }
                public function registerCaptureNotification(float $a, bool $skip): void { $this->captured = true; }
                public function save(): void {}
            };
        }
        public function getEntityId(): int { return 55; }
        public function getStoreId(): int { return 1; }
        public function getIncrementId(): string { return '000000055'; }
        public function getGrandTotal(): float { return 120.0; }
        public function getTotalDue(): float { return $this->due; }
        public function getOrderCurrencyCode(): string { return 'USD'; }
        public function getPayment(): object { return $this->payment; }
        public function setState(string $s): void { $this->state = $s; }
        public function getState(): string { return $this->state; }
        public function setStatus(string $s): void { $this->status = $s; }
        public function addCommentToStatusHistory(string $c): void { $this->comments[] = $c; }
        public function cancel(): void { $this->state = 'canceled'; }
        public function save(): void {}
        public function loadByIncrementId(string $inc): self { return $this; }
    }
    class OrderFactory { public function __construct(public Order $o) {} public function create(): Order { return $this->o; } }
}
namespace Magento\Sales\Api {
    interface OrderRepositoryInterface { public function save(object $o): void; }
}

namespace {
    require_once dirname(__DIR__, 2) . '/_shared/php/src/SdkBootstrap.php';
    \JamsrPayPluginCore\SdkBootstrap::register(dirname(__DIR__));
    require_once dirname(__DIR__, 2) . '/_shared/php/tests/MockTransport.php';
    require_once __DIR__ . '/../Model/Config.php';
    require_once __DIR__ . '/../Model/PaymentMethod.php';
    require_once __DIR__ . '/../Controller/Checkout/Redirect.php';
    require_once __DIR__ . '/../Controller/Webhook/Index.php';

    use JamsrPay\Gateway\Controller\Checkout\Redirect;
    use JamsrPay\Gateway\Controller\Webhook\Index as WebhookIndex;
    use JamsrPay\Gateway\Model\Config;
    use JamsrPay\Http\HttpRequest;
    use JamsrPay\Http\HttpResponse;
    use JamsrPay\JamsrPayClient;
    use JamsrPay\Webhooks\Webhook;
    use JamsrPayPluginCore\Tests\MockTransport;
    use Magento\Checkout\Model\Session;
    use Magento\Framework\App\Action\Context;
    use Magento\Framework\App\Config\ScopeConfigInterface;
    use Magento\Framework\Controller\Result\JsonFactory;
    use Magento\Framework\UrlInterface;
    use Magento\Sales\Api\OrderRepositoryInterface;
    use Magento\Sales\Model\Order;
    use Magento\Sales\Model\OrderFactory;

    $assert = static function (bool $cond, string $msg): void {
        if (!$cond) { fwrite(STDERR, "FAIL (Magento): {$msg}\n"); exit(1); }
    };

    $scope = new class implements ScopeConfigInterface {
        public function getValue(string $path, string $scope = 'default', mixed $scopeCode = null): mixed
        {
            return str_ends_with($path, 'api_key') ? 'apisec_test_m2' : (str_ends_with($path, 'webhook_secret') ? 'whsec_test_m2' : 'auto');
        }
    };
    $cfg = new Config($scope);
    $order = new Order();
    $session = new Session($order);
    $url = new class implements UrlInterface { public function getUrl(string $r, array $p = []): string { return 'https://m2.example/' . $r; } };

    $transport = new MockTransport(static function (HttpRequest $req): HttpResponse {
        if ($req->method === 'POST' && str_ends_with($req->url, '/v1/payment-intents')) {
            return new HttpResponse(201, [], json_encode([
                'id' => 'pay_m2_1', 'store_id' => 'store_m2', 'pricing_currency' => 'USD',
                'status' => 'AWAITING_PAYMENT', 'checkout_url' => 'https://pay-sandbox.jamsrpay.cloud/p/pay_m2_1',
            ], JSON_THROW_ON_ERROR));
        }
        if ($req->method === 'GET' && str_ends_with($req->url, '/v1/invoices/inv_m2_1')) {
            return new HttpResponse(200, [], json_encode([
                'id' => 'inv_m2_1', 'store_id' => 'store_m2', 'status' => 'PAID',
                'asset_id' => 'USDT', 'network_id' => 'ETH_MAINNET',
                'checkout_url' => 'https://pay-sandbox.jamsrpay.cloud/p/pay_m2_1',
                'amounts' => ['pricing' => ['currency' => 'USD', 'decimals' => 2, 'atomic' => '12000', 'formatted' => '120', 'display' => '120 USD']],
                'payment_intent' => ['id' => 'pay_m2_1', 'external_id' => '000000055'],
                'transactions' => [],
            ], JSON_THROW_ON_ERROR));
        }
        return new HttpResponse(404, [], '{}');
    });
    $client = new JamsrPayClient('apisec_test_m2', [], $transport);

    $redirect = new Redirect(new Context(), $session, $cfg, $url, $client);
    $redirect->execute();
    $assert($order->payment->info['jamsrpay_payment_intent_id'] === 'pay_m2_1', 'Redirect stored intent ID');

    $repo = new class implements OrderRepositoryInterface { public function save(object $o): void {} };
    $wh = new WebhookIndex(new Context(), $cfg, new OrderFactory($order), $repo, new JsonFactory(), $client);
    $now = 1764768000;
    $raw = json_encode(['type' => 'invoice.paid', 'data' => ['invoice_id' => 'inv_m2_1', 'store_id' => 'store_m2', 'status' => 'PAID']], JSON_THROW_ON_ERROR);
    $sig = Webhook::signPayload($raw, 'whsec_test_m2', $now);
    $res = $wh->handleWebhook($raw, ['Webhook-Signature' => $sig], $now);
    $assert($res['status'] === 200 && $order->payment->captured === true && $order->state === 'processing', 'Magento captured and marked processing');

    echo "PASS: Magento 2 plugin test suite\n";
}
