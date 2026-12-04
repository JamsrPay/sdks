<?php

declare(strict_types=1);

namespace JamsrPay\Gateway\Controller\Checkout;

use JamsrPay\Gateway\Model\Config;
use JamsrPay\JamsrPayClient;
use JamsrPayPluginCore\GatewayHelper;
use Magento\Checkout\Model\Session;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\UrlInterface;
use Magento\Sales\Model\Order;

class Redirect extends Action
{
    private ?JamsrPayClient $clientOverride = null;

    public function __construct(
        Context $context,
        private readonly Session $checkoutSession,
        private readonly Config $config,
        private readonly UrlInterface $urlBuilder,
        ?JamsrPayClient $clientOverride = null
    ) {
        parent::__construct($context);
        $this->clientOverride = $clientOverride;
    }

    public function execute()
    {
        $order = $this->checkoutSession->getLastRealOrder();
        if (!$order || !$order->getEntityId()) {
            return $this->resultRedirectFactory->create()->setPath('checkout/cart');
        }

        $client = $this->clientOverride ?? $this->config->makeClient((int) $order->getStoreId());
        $incrementId = (string) $order->getIncrementId();
        $checkout = GatewayHelper::createCheckoutIntent($client, [
            'plugin_prefix' => 'magento',
            'order_id' => $incrementId,
            'amount' => number_format((float) $order->getGrandTotal(), 2, '.', ''),
            'currency' => (string) $order->getOrderCurrencyCode(),
            'redirect_url' => $this->urlBuilder->getUrl('jamsrpay/checkout/returnaction', ['_secure' => true]),
            'title' => 'Order #' . $incrementId,
        ]);

        $payment = $order->getPayment();
        if ($payment) {
            $payment->setAdditionalInformation('jamsrpay_payment_intent_id', $checkout['payment_intent_id']);
            $payment->save();
        }
        $order->setState(Order::STATE_PENDING_PAYMENT);
        $order->setStatus('pending_payment');
        $order->addCommentToStatusHistory('Awaiting JamsrPay crypto payment (' . $checkout['payment_intent_id'] . ').');
        $order->save();

        return $this->resultRedirectFactory->create()->setUrl($checkout['checkout_url']);
    }
}
