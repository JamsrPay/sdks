<?php

declare(strict_types=1);

namespace Shopware\Core\Framework {
    class Plugin {}
    class Context {}
}
namespace Shopware\Core\Framework\Plugin\Context {
    class InstallContext {}
    class UninstallContext {}
    class ActivateContext {}
    class DeactivateContext {}
}
namespace Shopware\Core\System\SystemConfig {
    class SystemConfigService
    {
        public array $values = [
            'JamsrPayShopware6.config.apiKey' => 'apisec_test_sw6',
            'JamsrPayShopware6.config.webhookSecret' => 'whsec_test_sw6',
            'JamsrPayShopware6.config.environment' => 'auto',
        ];
        public function get(string $key, ?string $sc = null): mixed { return $this->values[$key] ?? ''; }
    }
}
namespace Shopware\Core\Checkout\Order\Aggregate\OrderTransaction {
    use Shopware\Core\Framework\Context;
    class OrderTransactionStateHandler
    {
        public array $transitions = [];
        public function process(string $id, Context $c): void { $this->transitions[] = ['process', $id]; }
        public function paid(string $id, Context $c): void { $this->transitions[] = ['paid', $id]; }
        public function cancel(string $id, Context $c): void { $this->transitions[] = ['cancel', $id]; }
    }
}
namespace Shopware\Core\Checkout\Payment {
    class PaymentException extends \RuntimeException
    {
        public static function asyncProcessInterrupted(string $id, string $msg, ?\Throwable $e = null): self
        {
            return new self($msg, 0, $e);
        }
    }
}
namespace Shopware\Core\Checkout\Payment\Cart {
    class AsyncPaymentTransactionStruct
    {
        public function __construct(private object $order, private object $tx, private string $returnUrl) {}
        public function getOrder(): object { return $this->order; }
        public function getOrderTransaction(): object { return $this->tx; }
        public function getReturnUrl(): string { return $this->returnUrl; }
    }
}
namespace Shopware\Core\Checkout\Payment\Cart\PaymentHandler {
    use Shopware\Core\Checkout\Payment\Cart\AsyncPaymentTransactionStruct;
    use Shopware\Core\Framework\Validation\DataBag\RequestDataBag;
    use Shopware\Core\System\SalesChannel\SalesChannelContext;
    use Symfony\Component\HttpFoundation\RedirectResponse;
    use Symfony\Component\HttpFoundation\Request;
    interface AsynchronousPaymentHandlerInterface
    {
        public function pay(AsyncPaymentTransactionStruct $t, RequestDataBag $d, SalesChannelContext $s): RedirectResponse;
        public function finalize(AsyncPaymentTransactionStruct $t, Request $r, SalesChannelContext $s): void;
    }
}
namespace Shopware\Core\Framework\Validation\DataBag { class RequestDataBag {} }
namespace Shopware\Core\System\SalesChannel {
    use Shopware\Core\Framework\Context;
    class SalesChannelContext
    {
        public function getSalesChannelId(): string { return 'sc_1'; }
        public function getContext(): Context { return new Context(); }
    }
}
namespace Shopware\Core\Framework\DataAbstractionLayer\Search { class Criteria { public function __construct(public array $ids = []) {} } }
namespace Shopware\Core\Framework\DataAbstractionLayer {
    use Shopware\Core\Framework\Context;
    use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
    class EntityRepository
    {
        public ?object $item = null;
        public function search(Criteria $c, Context $ctx): object
        {
            $item = $this->item;
            return new class($item) {
                public function __construct(private ?object $item) {}
                public function first(): ?object { return $this->item; }
            };
        }
    }
}
namespace Symfony\Component\HttpFoundation {
    class RedirectResponse { public function __construct(public string $url) {} }
    class HeaderBag { public function all(): array { return []; } }
    class Request { public HeaderBag $headers; public function __construct() { $this->headers = new HeaderBag(); } public function getContent(): string { return ''; } }
    class JsonResponse { public function __construct(public mixed $data, public int $status = 200) {} }
}
namespace Symfony\Component\Routing\Attribute { #[\Attribute] class Route { public function __construct(mixed ...$args) {} } }

namespace {
    require_once dirname(__DIR__, 2) . '/_shared/php/src/SdkBootstrap.php';
    \JamsrPayPluginCore\SdkBootstrap::register(dirname(__DIR__));
    require_once dirname(__DIR__, 2) . '/_shared/php/tests/MockTransport.php';
    require_once __DIR__ . '/../src/Service/JamsrPayPaymentHandler.php';
    require_once __DIR__ . '/../src/Controller/WebhookController.php';

    use JamsrPay\Http\HttpRequest;
    use JamsrPay\Http\HttpResponse;
    use JamsrPay\JamsrPayClient;
    use JamsrPay\Shopware6\Controller\WebhookController;
    use JamsrPay\Shopware6\Service\JamsrPayPaymentHandler;
    use JamsrPay\Webhooks\Webhook;
    use JamsrPayPluginCore\Tests\MockTransport;
    use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionStateHandler;
    use Shopware\Core\Checkout\Payment\Cart\AsyncPaymentTransactionStruct;
    use Shopware\Core\Framework\Context;
    use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
    use Shopware\Core\Framework\Validation\DataBag\RequestDataBag;
    use Shopware\Core\System\SalesChannel\SalesChannelContext;
    use Shopware\Core\System\SystemConfig\SystemConfigService;

    $assert = static function (bool $cond, string $msg): void {
        if (!$cond) { fwrite(STDERR, "FAIL (Shopware 6): {$msg}\n"); exit(1); }
    };

    $transport = new MockTransport(static function (HttpRequest $req): HttpResponse {
        if ($req->method === 'POST' && str_ends_with($req->url, '/v1/payment-intents')) {
            return new HttpResponse(201, [], json_encode([
                'id' => 'pay_sw6_1', 'store_id' => 'store_sw6', 'pricing_currency' => 'EUR',
                'status' => 'AWAITING_PAYMENT', 'checkout_url' => 'https://pay-sandbox.jamsrpay.cloud/p/pay_sw6_1',
            ], JSON_THROW_ON_ERROR));
        }
        if ($req->method === 'GET' && str_ends_with($req->url, '/v1/invoices/inv_sw6_1')) {
            return new HttpResponse(200, [], json_encode([
                'id' => 'inv_sw6_1', 'store_id' => 'store_sw6', 'status' => 'PAID',
                'asset_id' => 'EURC', 'network_id' => 'ETH_MAINNET',
                'checkout_url' => 'https://pay-sandbox.jamsrpay.cloud/p/pay_sw6_1',
                'amounts' => ['pricing' => ['currency' => 'EUR', 'decimals' => 2, 'atomic' => '8900', 'formatted' => '89', 'display' => '89 EUR']],
                'payment_intent' => ['id' => 'pay_sw6_1', 'external_id' => 'tx_uuid_1'],
                'transactions' => [],
            ], JSON_THROW_ON_ERROR));
        }
        return new HttpResponse(404, [], '{}');
    });

    $client = new JamsrPayClient('apisec_test_sw6', [], $transport);
    $sysCfg = new SystemConfigService();
    $stateHandler = new OrderTransactionStateHandler();
    $handler = new JamsrPayPaymentHandler($sysCfg, $stateHandler, $client);

    $order = new class {
        public function getOrderNumber(): string { return 'SW1001'; }
        public function getAmountTotal(): float { return 89.0; }
        public function getCurrency(): object { return new class { public function getIsoCode(): string { return 'EUR'; } }; }
    };
    $tx = new class($order) {
        public function __construct(private object $o) {}
        public function getId(): string { return 'tx_uuid_1'; }
        public function getOrder(): object { return $this->o; }
        public function getStateMachineState(): object { return new class { public function getTechnicalName(): string { return 'in_progress'; } }; }
    };

    $redirect = $handler->pay(new AsyncPaymentTransactionStruct($order, $tx, 'https://sw6.example/return'), new RequestDataBag(), new SalesChannelContext());
    $assert($redirect->url === 'https://pay-sandbox.jamsrpay.cloud/p/pay_sw6_1', 'Shopware pay redirects');

    $repo = new EntityRepository();
    $repo->item = $tx;
    $wh = new WebhookController($sysCfg, $stateHandler, $repo, $client);
    $now = 1764768000;
    $raw = json_encode(['type' => 'invoice.paid', 'data' => ['invoice_id' => 'inv_sw6_1', 'store_id' => 'store_sw6', 'status' => 'PAID']], JSON_THROW_ON_ERROR);
    $sig = Webhook::signPayload($raw, 'whsec_test_sw6', $now);
    $res = $wh->handleWebhook($raw, ['Webhook-Signature' => $sig], new Context(), $now);
    $assert($res['status'] === 200 && end($stateHandler->transitions) === ['paid', 'tx_uuid_1'], 'Shopware marked transaction paid');

    echo "PASS: Shopware 6 plugin test suite\n";
}
