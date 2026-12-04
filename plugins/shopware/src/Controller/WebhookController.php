<?php

declare(strict_types=1);

namespace JamsrPay\Shopware6\Controller;

use JamsrPay\Exception\JamsrPayException;
use JamsrPay\JamsrPayClient;
use JamsrPayPluginCore\GatewayHelper;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionStateHandler;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults: ['_routeScope' => ['store-api']])]
class WebhookController
{
    private const CFG_PREFIX = 'JamsrPayShopware6.config.';
    private ?JamsrPayClient $clientOverride = null;

    public function __construct(
        private readonly SystemConfigService $systemConfig,
        private readonly OrderTransactionStateHandler $transactionStateHandler,
        private readonly EntityRepository $orderTransactionRepository,
        ?JamsrPayClient $clientOverride = null
    ) {
        $this->clientOverride = $clientOverride;
    }

    #[Route(path: '/store-api/jamsrpay/webhook', name: 'store-api.jamsrpay.webhook', defaults: ['auth_required' => false], methods: ['POST'])]
    public function webhook(Request $request, Context $context): JsonResponse
    {
        $res = $this->handleWebhook((string) $request->getContent(), $request->headers->all(), $context);
        return new JsonResponse($res['body'], $res['status']);
    }

    /**
     * @param string|array<string, string|list<string>> $headersOrSignature
     * @return array{status: int, body: array<string, mixed>}
     */
    public function handleWebhook(
        string $rawBody,
        string|array $headersOrSignature,
        Context $context,
        ?int $nowTimestamp = null
    ): array {
        $secret = trim((string) $this->systemConfig->get(self::CFG_PREFIX . 'webhookSecret'));
        if ($secret === '') {
            return ['status' => 500, 'body' => ['error' => 'webhookSecret not configured']];
        }

        try {
            $client = $this->clientOverride ?? GatewayHelper::makeClient(trim((string) $this->systemConfig->get(self::CFG_PREFIX . 'apiKey')));
            $rec = GatewayHelper::reconcileWebhook($client, $rawBody, $headersOrSignature, $secret, 300, $nowTimestamp);
        } catch (JamsrPayException $e) {
            return ['status' => 401, 'body' => ['error' => $e->getMessage()]];
        } catch (\Throwable $e) {
            return ['status' => 500, 'body' => ['error' => $e->getMessage()]];
        }

        $txId = (string) ($rec['external_id'] ?? '');
        if ($txId === '') {
            return ['status' => 404, 'body' => ['error' => 'OrderTransaction external_id missing']];
        }

        $tx = $this->orderTransactionRepository->search(new Criteria([$txId]), $context)->first();
        if (!$tx) {
            return ['status' => 404, 'body' => ['error' => 'OrderTransaction not found']];
        }

        $order = $tx->getOrder();
        if ($order) {
            GatewayHelper::assertOrderMatches(
                $rec,
                number_format((float) $order->getAmountTotal(), 2, '.', ''),
                (string) ($order->getCurrency()?->getIsoCode() ?? 'USD'),
                null,
                $txId
            );
        }

        $stateTechName = (string) ($tx->getStateMachineState()?->getTechnicalName() ?? '');
        if ($rec['action'] === 'mark_paid') {
            if ($stateTechName === 'paid') {
                return ['status' => 200, 'body' => ['received' => true, 'idempotent' => true, 'transaction_id' => $txId]];
            }
            $this->transactionStateHandler->paid($txId, $context);
        } elseif ($rec['action'] === 'mark_expired' && $stateTechName !== 'paid') {
            $this->transactionStateHandler->cancel($txId, $context);
        }

        return ['status' => 200, 'body' => ['received' => true, 'action' => $rec['action'], 'transaction_id' => $txId]];
    }
}
