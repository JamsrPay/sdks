<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use JamsrPay\Exception\JamsrPayException;
use JamsrPay\JamsrPayClient;
use JamsrPayPluginCore\GatewayHelper;

class JamsrPay_Gateway extends GatewayBase
{
    private ?JamsrPayClient $clientOverride = null;

    public function __construct(?JamsrPayClient $clientOverride = null)
    {
        $this->clientOverride = $clientOverride;
        $name = 'JamsrPay';
        $author = '<a href="https://jamsrpay.cloud" target="_blank" rel="noopener">JamsrPay</a>';
        $gatewayVersion = '0.1.0';
        $storeVersion = '1.8.0';
        $settingsPath = __DIR__ . '/gateway_settings/settings.php';

        parent::__construct($name, $author, $gatewayVersion, $storeVersion, $settingsPath);
    }

    public function onCheckoutPageLoad(TemplateBase $template, Customer $customer): void
    {
    }

    public function processOrder(Order $order): void
    {
        $totalCents = (int) $order->getAmount()->getTotalCents();
        $currency = (string) $order->getAmount()->getCurrency();
        $amountStr = number_format($totalCents / 100, 2, '.', '');

        $checkout = GatewayHelper::createCheckoutIntent($this->makeClient(), [
            'plugin_prefix' => 'nameless',
            'order_id' => (string) $order->data()->id,
            'amount' => $amountStr,
            'currency' => $currency,
            'redirect_url' => $this->getReturnURL(),
            'title' => 'Store Order #' . $order->data()->id,
            'description' => $order->getDescription(),
        ]);

        if ($this->clientOverride !== null) {
            $order->jamsrpay_checkout_url = $checkout['checkout_url'];
            return;
        }
        Redirect::to($checkout['checkout_url']);
    }

    public function handleReturn(): bool
    {
        return true;
    }

    public function handleListener(): void
    {
        $rawBody = (string) file_get_contents('php://input');
        $headers = GatewayHelper::extractServerHeaders($_SERVER);
        $res = $this->handleListenerRequest($rawBody, $headers);
        http_response_code($res['status']);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($res['body'], JSON_THROW_ON_ERROR);
    }

    /**
     * @param string|array<string, string|list<string>> $headersOrSignature
     * @return array{status: int, body: array<string, mixed>}
     */
    public function handleListenerRequest(
        string $rawBody,
        string|array $headersOrSignature,
        ?callable $orderLookup = null,
        ?int $nowTimestamp = null
    ): array {
        $secret = trim((string) StoreConfig::get('jamsrpay.webhook_secret'));
        if ($secret === '') {
            return ['status' => 500, 'body' => ['error' => 'jamsrpay.webhook_secret is not configured']];
        }

        try {
            $rec = GatewayHelper::reconcileWebhook($this->makeClient(), $rawBody, $headersOrSignature, $secret, 300, $nowTimestamp);
        } catch (JamsrPayException $e) {
            return ['status' => 401, 'body' => ['error' => $e->getMessage()]];
        } catch (\Throwable $e) {
            return ['status' => 500, 'body' => ['error' => $e->getMessage()]];
        }

        $orderId = !empty($rec['external_id']) && ctype_digit((string) $rec['external_id'])
            ? (int) $rec['external_id']
            : 0;
        if ($orderId <= 0) {
            return ['status' => 404, 'body' => ['error' => 'Missing external_id']];
        }

        if ($orderLookup !== null) {
            $orderMeta = $orderLookup($orderId);
            if ($orderMeta !== null) {
                GatewayHelper::assertOrderMatches($rec, $orderMeta['amount'], $orderMeta['currency'], null, (string) $orderId);
            }
        }

        if ($rec['action'] === 'mark_paid') {
            $cents = (int) round((float) ($rec['pricing_amount'] ?? '0') * 100);
            $payment = new Payment($rec['invoice_id'], 'order_id');
            $payment->handlePaymentEvent(Payment::COMPLETED, [
                'order_id' => $orderId,
                'gateway_id' => $this->getId(),
                'transaction' => $rec['invoice_id'],
                'amount_cents' => $cents,
                'currency' => (string) ($rec['pricing_currency'] ?? 'USD'),
                'fee_cents' => 0,
            ]);
        }

        return ['status' => 200, 'body' => ['received' => true, 'action' => $rec['action'], 'order_id' => $orderId]];
    }

    private function makeClient(): JamsrPayClient
    {
        if ($this->clientOverride !== null) {
            return $this->clientOverride;
        }
        return GatewayHelper::makeClient((string) StoreConfig::get('jamsrpay.api_key'), [
            'base_url' => (string) StoreConfig::get('jamsrpay.base_url'),
        ]);
    }
}
