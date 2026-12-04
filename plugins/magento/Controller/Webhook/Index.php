<?php

declare(strict_types=1);

namespace JamsrPay\Gateway\Controller\Webhook;

use JamsrPay\Exception\JamsrPayException;
use JamsrPay\Gateway\Model\Config;
use JamsrPay\JamsrPayClient;
use JamsrPayPluginCore\GatewayHelper;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\OrderFactory;

class Index extends Action implements CsrfAwareActionInterface
{
    private ?JamsrPayClient $clientOverride = null;

    public function __construct(
        Context $context,
        private readonly Config $config,
        private readonly OrderFactory $orderFactory,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly JsonFactory $resultJsonFactory,
        ?JamsrPayClient $clientOverride = null
    ) {
        parent::__construct($context);
        $this->clientOverride = $clientOverride;
    }

    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return null;
    }

    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return true;
    }

    public function execute()
    {
        $rawBody = (string) $this->getRequest()->getContent();
        $headers = GatewayHelper::extractServerHeaders($_SERVER);
        $res = $this->handleWebhook($rawBody, $headers);
        $result = $this->resultJsonFactory->create();
        $result->setHttpResponseCode($res['status']);
        $result->setData($res['body']);
        return $result;
    }

    /**
     * @param string|array<string, string|list<string>> $headersOrSignature
     * @return array{status: int, body: array<string, mixed>}
     */
    public function handleWebhook(string $rawBody, string|array $headersOrSignature, ?int $nowTimestamp = null): array
    {
        $secret = $this->config->getWebhookSecret();
        if ($secret === '') {
            return ['status' => 500, 'body' => ['error' => 'webhook_secret not configured']];
        }

        try {
            $client = $this->clientOverride ?? $this->config->makeClient();
            $rec = GatewayHelper::reconcileWebhook($client, $rawBody, $headersOrSignature, $secret, 300, $nowTimestamp);
        } catch (JamsrPayException $e) {
            return ['status' => 401, 'body' => ['error' => $e->getMessage()]];
        } catch (\Throwable $e) {
            return ['status' => 500, 'body' => ['error' => $e->getMessage()]];
        }

        $incrementId = (string) ($rec['external_id'] ?? '');
        if ($incrementId === '') {
            return ['status' => 404, 'body' => ['error' => 'Magento order increment_id missing']];
        }

        $order = $this->orderFactory->create()->loadByIncrementId($incrementId);
        if (!$order || !$order->getEntityId()) {
            return ['status' => 404, 'body' => ['error' => 'Magento order not found']];
        }

        $payment = $order->getPayment();
        $expectedPi = $payment ? (string) $payment->getAdditionalInformation('jamsrpay_payment_intent_id') : '';
        GatewayHelper::assertOrderMatches(
            $rec,
            number_format((float) $order->getGrandTotal(), 2, '.', ''),
            (string) $order->getOrderCurrencyCode(),
            $expectedPi !== '' ? $expectedPi : null,
            $incrementId
        );

        if ($rec['action'] === 'mark_paid') {
            if ($order->getState() === Order::STATE_PROCESSING || $order->getState() === Order::STATE_COMPLETE || (float) $order->getTotalDue() <= 0.0) {
                return ['status' => 200, 'body' => ['received' => true, 'idempotent' => true, 'increment_id' => $incrementId]];
            }
            if ($payment) {
                $payment->setTransactionId($rec['invoice_id']);
                $payment->setAdditionalInformation('jamsrpay_invoice_id', $rec['invoice_id']);
                $payment->registerCaptureNotification((float) $order->getGrandTotal(), true);
            }
            $order->setState(Order::STATE_PROCESSING);
            $order->setStatus('processing');
            $order->addCommentToStatusHistory('JamsrPay crypto payment confirmed. Invoice: ' . $rec['invoice_id']);
            $this->orderRepository->save($order);
        } elseif ($rec['action'] === 'mark_expired' && $order->getState() === Order::STATE_PENDING_PAYMENT) {
            $order->cancel();
            $order->addCommentToStatusHistory('JamsrPay invoice expired: ' . $rec['invoice_id']);
            $this->orderRepository->save($order);
        }

        return ['status' => 200, 'body' => ['received' => true, 'action' => $rec['action'], 'increment_id' => $incrementId]];
    }
}
