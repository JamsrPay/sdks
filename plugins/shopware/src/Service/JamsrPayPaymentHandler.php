<?php

declare(strict_types=1);

namespace JamsrPay\Shopware6\Service;

use JamsrPay\JamsrPayClient;
use JamsrPayPluginCore\GatewayHelper;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionStateHandler;
use Shopware\Core\Checkout\Payment\Cart\AsyncPaymentTransactionStruct;
use Shopware\Core\Checkout\Payment\Cart\PaymentHandler\AsynchronousPaymentHandlerInterface;
use Shopware\Core\Checkout\Payment\PaymentException;
use Shopware\Core\Framework\Validation\DataBag\RequestDataBag;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

class JamsrPayPaymentHandler implements AsynchronousPaymentHandlerInterface
{
    private const CFG_PREFIX = 'JamsrPayShopware6.config.';
    private ?JamsrPayClient $clientOverride = null;

    public function __construct(
        private readonly SystemConfigService $systemConfig,
        private readonly OrderTransactionStateHandler $transactionStateHandler,
        ?JamsrPayClient $clientOverride = null
    ) {
        $this->clientOverride = $clientOverride;
    }

    public function pay(
        AsyncPaymentTransactionStruct $transaction,
        RequestDataBag $dataBag,
        SalesChannelContext $salesChannelContext
    ): RedirectResponse {
        $order = $transaction->getOrder();
        $txId = $transaction->getOrderTransaction()->getId();
        $salesChannelId = $salesChannelContext->getSalesChannelId();
        $currencyIso = (string) ($order->getCurrency()?->getIsoCode() ?? 'USD');
        $amount = number_format((float) $order->getAmountTotal(), 2, '.', '');

        try {
            $checkout = GatewayHelper::createCheckoutIntent($this->makeClient($salesChannelId), [
                'plugin_prefix' => 'shopware',
                'order_id' => $txId,
                'amount' => $amount,
                'currency' => $currencyIso,
                'redirect_url' => $transaction->getReturnUrl(),
                'title' => 'Order #' . ($order->getOrderNumber() ?? $txId),
            ]);

            $this->transactionStateHandler->process($txId, $salesChannelContext->getContext());
            return new RedirectResponse($checkout['checkout_url']);
        } catch (\Throwable $e) {
            throw PaymentException::asyncProcessInterrupted($txId, 'JamsrPay error: ' . $e->getMessage(), $e);
        }
    }

    public function finalize(
        AsyncPaymentTransactionStruct $transaction,
        Request $request,
        SalesChannelContext $salesChannelContext
    ): void {
        // Authoritative settlement happens asynchronously via /store-api/jamsrpay/webhook.
    }

    public function makeClient(?string $salesChannelId = null): JamsrPayClient
    {
        if ($this->clientOverride !== null) {
            return $this->clientOverride;
        }
        $opts = [];
        $env = trim((string) $this->systemConfig->get(self::CFG_PREFIX . 'environment', $salesChannelId));
        if ($env !== '' && $env !== 'auto') {
            $opts['environment'] = $env;
        }
        $base = trim((string) $this->systemConfig->get(self::CFG_PREFIX . 'customBaseUrl', $salesChannelId));
        if ($base !== '') {
            $opts['base_url'] = $base;
        }
        $apiKey = trim((string) $this->systemConfig->get(self::CFG_PREFIX . 'apiKey', $salesChannelId));
        return GatewayHelper::makeClient($apiKey, $opts);
    }
}
