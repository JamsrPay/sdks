<?php

declare(strict_types=1);

use JamsrPay\Exception\JamsrPayException;
use JamsrPayPluginCore\GatewayHelper;

class JamsrpayWebhookModuleFrontController extends ModuleFrontController
{
    public $ajax = true;

    public function postProcess(): void
    {
        $rawBody = (string) file_get_contents('php://input');
        $headers = GatewayHelper::extractServerHeaders($_SERVER);
        $res = $this->handlePayload($rawBody, $headers);
        http_response_code($res['status']);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($res['body'], JSON_THROW_ON_ERROR);
        exit;
    }

    /**
     * @param string|array<string, string|list<string>> $headersOrSignature
     * @return array{status: int, body: array<string, mixed>}
     */
    public function handlePayload(string $rawBody, string|array $headersOrSignature, ?int $nowTimestamp = null): array
    {
        $secret = trim((string) Configuration::get('JAMSRPAY_WEBHOOK_SECRET'));
        if ($secret === '') {
            return ['status' => 500, 'body' => ['error' => 'JAMSRPAY_WEBHOOK_SECRET not configured']];
        }

        try {
            $rec = GatewayHelper::reconcileWebhook(
                $this->module->makeClient(),
                $rawBody,
                $headersOrSignature,
                $secret,
                300,
                $nowTimestamp
            );
        } catch (JamsrPayException $e) {
            return ['status' => 401, 'body' => ['error' => $e->getMessage()]];
        } catch (\Throwable $e) {
            return ['status' => 500, 'body' => ['error' => $e->getMessage()]];
        }

        $orderId = !empty($rec['external_id']) && ctype_digit((string) $rec['external_id'])
            ? (int) $rec['external_id']
            : 0;
        if ($orderId <= 0) {
            return ['status' => 404, 'body' => ['error' => 'PrestaShop order external_id missing']];
        }

        $order = new Order($orderId);
        if (!Validate::isLoadedObject($order)) {
            return ['status' => 404, 'body' => ['error' => 'Order not found']];
        }

        $currency = new Currency((int) $order->id_currency);
        GatewayHelper::assertOrderMatches($rec, (string) $order->total_paid, (string) $currency->iso_code, null, (string) $orderId);

        if ($rec['action'] === 'mark_paid') {
            if ($order->hasBeenPaid()) {
                return ['status' => 200, 'body' => ['received' => true, 'idempotent' => true, 'order_id' => $orderId]];
            }
            $history = new OrderHistory();
            $history->id_order = $orderId;
            $history->changeIdOrderState((int) Configuration::get('PS_OS_PAYMENT'), $orderId);
            $history->addWithemail(true);
        } elseif ($rec['action'] === 'mark_expired' && !$order->hasBeenPaid()) {
            $history = new OrderHistory();
            $history->id_order = $orderId;
            $history->changeIdOrderState((int) Configuration::get('PS_OS_CANCELED'), $orderId);
            $history->addWithemail(true);
        }

        return ['status' => 200, 'body' => ['received' => true, 'action' => $rec['action'], 'order_id' => $orderId]];
    }
}
