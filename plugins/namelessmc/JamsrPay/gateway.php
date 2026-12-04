<?php

declare(strict_types=1);

use JamsrPay\Exception\JamsrPayException;
use JamsrPay\JamsrPayClient;
use JamsrPayPluginCore\GatewayHelper;
use JamsrPayPluginCore\SdkBootstrap;

if (!class_exists(GatewayHelper::class)) {
    $dir = __DIR__;
    for ($i = 0; $i < 6; $i++) {
        foreach ([
            $dir . '/vendor/jamsrpay/plugin-core/src/SdkBootstrap.php',
            $dir . '/_shared/php/src/SdkBootstrap.php',
        ] as $file) {
            if (is_file($file)) {
                require_once $file;
                SdkBootstrap::register(__DIR__);
                break 2;
            }
        }
        $parent = dirname($dir);
        if ($parent === $dir) {
            break;
        }
        $dir = $parent;
    }
}

class JamsrPay_Gateway extends GatewayBase
{
    private ?JamsrPayClient $clientOverride = null;

    public function __construct(?JamsrPayClient $clientOverride = null)
    {
        $this->clientOverride = $clientOverride;
        $name = 'JamsrPay';
        $author = '<a href="https://jamsrpay.cloud" target="_blank">JamsrPay</a>';
        $gatewayVersion = '0.1.0';
        $storeVersion = '1.8.0';
        $settings = __DIR__ . '/gateway_settings/settings.php';

        parent::__construct($name, $author, $gatewayVersion, $storeVersion, $settings);
    }

    public function onCheckoutPageLoad(TemplateBase $template, Customer $customer): void
    {
    }

    public function processOrder(Order $order): void
    {
        $orderId = (string) $order->data()->id;
        $currency = (string) $order->getAmount()->getCurrency();
        $totalCents = (int) $order->getAmount()->getTotalCents();
        $formattedAmount = number_format($totalCents / 100, 2, '.', '');

        $checkout = GatewayHelper::createCheckoutIntent($this->makeClient(), [
            'plugin_prefix' => 'namelessmc',
            'order_id' => $orderId,
            'amount' => $formattedAmount,
            'currency' => $currency,
            'redirect_url' => $this->getReturnURL(),
            'title' => 'Store Order #' . $orderId,
        ]);

        if ($this->clientOverride !== null) {
            return;
        }

        if (class_exists('Redirect')) {
            Redirect::to($checkout['checkout_url']);
        }
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function handleWebhookPayload(
        string $rawBody,
        string|array $headersOrSignature,
        ?callable $orderLoader = null,
        ?int $nowTimestamp = null
    ): array {
        $secret = trim((string) StoreConfig::get('jamsrpay/webhook_secret'));
        if ($secret === '') {
            return ['status' => 500, 'body' => ['error' => 'webhook_secret not configured']];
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
            return ['status' => 404, 'body' => ['error' => 'Order ID missing']];
        }

        if ($orderLoader !== null) {
            $orderMeta = $orderLoader($orderId);
            if ($orderMeta !== null) {
                GatewayHelper::assertOrderMatches($rec, $orderMeta['amount'], $orderMeta['currency'], null, (string) $orderId);
            }
        }

        $eventType = match ($rec['action']) {
            'mark_paid' => Payment::COMPLETED,
            'mark_confirming', 'created' => Payment::PENDING,
            'mark_expired' => Payment::DENIED,
            default => null,
        };

        if ($eventType !== null) {
            $this->handlePaymentEvent($eventType, [
                'order_id' => $orderId,
                'gateway_id' => $this->getId(),
                'transaction' => $rec['invoice_id'],
                'amount_cents' => $rec['pricing_amount'] !== null ? (int) round(((float) $rec['pricing_amount']) * 100) : 0,
                'currency' => $rec['pricing_currency'] ?? 'USD',
                'fee_cents' => 0,
            ]);
        }

        return ['status' => 200, 'body' => ['received' => true, 'action' => $rec['action'], 'order_id' => $orderId]];
    }

    public function handleListener(): void
    {
        $rawBody = (string) file_get_contents('php://input');
        $headers = GatewayHelper::extractServerHeaders($_SERVER);
        $res = $this->handleWebhookPayload($rawBody, $headers);
        http_response_code($res['status']);
        header('Content-Type: application/json');
        echo json_encode($res['body'], JSON_THROW_ON_ERROR);
    }

    private function makeClient(): JamsrPayClient
    {
        if ($this->clientOverride !== null) {
            return $this->clientOverride;
        }
        $apiKey = (string) StoreConfig::get('jamsrpay/api_key');
        $baseUrl = (string) StoreConfig::get('jamsrpay/base_url');
        return GatewayHelper::makeClient($apiKey, $baseUrl !== '' ? ['base_url' => $baseUrl] : []);
    }
}

$gateway = new JamsrPay_Gateway();
