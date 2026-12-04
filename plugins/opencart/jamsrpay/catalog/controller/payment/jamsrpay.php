<?php

namespace Opencart\Catalog\Controller\Extension\Jamsrpay\Payment;

use JamsrPay\Exception\JamsrPayException;
use JamsrPay\JamsrPayClient;
use JamsrPayPluginCore\GatewayHelper;
use JamsrPayPluginCore\SdkBootstrap;

if (!class_exists(GatewayHelper::class)) {
    $dir = __DIR__;
    for ($i = 0; $i < 7; $i++) {
        foreach ([
            $dir . '/vendor/jamsrpay/plugin-core/src/SdkBootstrap.php',
            $dir . '/_shared/php/src/SdkBootstrap.php',
        ] as $file) {
            if (is_file($file)) {
                require_once $file;
                SdkBootstrap::register(dirname(__DIR__, 2));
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

class Jamsrpay extends \Opencart\System\Engine\Controller
{
    private ?JamsrPayClient $clientOverride = null;

    public function setClientOverride(JamsrPayClient $client): void
    {
        $this->clientOverride = $client;
    }

    public function index(): string
    {
        $this->load->language('extension/jamsrpay/payment/jamsrpay');
        $data['action'] = $this->url->link('extension/jamsrpay/payment/jamsrpay.confirm', 'language=' . $this->config->get('config_language'));
        return $this->load->view('extension/jamsrpay/payment/jamsrpay', $data);
    }

    public function confirm(): void
    {
        $this->load->language('extension/jamsrpay/payment/jamsrpay');
        $json = [];

        if (!isset($this->session->data['order_id'])) {
            $json['error'] = $this->language->get('error_order');
        } else {
            $this->load->model('checkout/order');
            $orderId = (int) $this->session->data['order_id'];
            $orderInfo = $this->model_checkout_order->getOrder($orderId);

            if (!$orderInfo) {
                $json['error'] = $this->language->get('error_order');
            } else {
                try {
                    $total = (float) $orderInfo['total'] * (float) ($orderInfo['currency_value'] ?? 1.0);
                    $returnUrl = $this->url->link('checkout/success', 'language=' . $this->config->get('config_language'), true);

                    $checkout = GatewayHelper::createCheckoutIntent($this->makeClient(), [
                        'plugin_prefix' => 'oc',
                        'order_id' => (string) $orderId,
                        'amount' => number_format($total, 2, '.', ''),
                        'currency' => (string) $orderInfo['currency_code'],
                        'redirect_url' => $returnUrl,
                        'title' => 'OpenCart Order #' . $orderId,
                    ]);

                    $pendingStatus = (int) ($this->config->get('payment_jamsrpay_pending_status_id') ?: $this->config->get('config_order_status_id'));
                    $this->model_checkout_order->addHistory($orderId, $pendingStatus, 'JamsrPay PaymentIntent: ' . $checkout['payment_intent_id']);
                    $json['redirect'] = $checkout['checkout_url'];
                } catch (\Throwable $e) {
                    $json['error'] = $e->getMessage();
                }
            }
        }

        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json));
    }

    public function webhook(): void
    {
        $rawBody = (string) file_get_contents('php://input');
        $headers = GatewayHelper::extractServerHeaders($_SERVER);
        $res = $this->handleWebhook($rawBody, $headers);
        http_response_code($res['status']);
        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($res['body'], JSON_THROW_ON_ERROR));
    }

    /**
     * @param string|array<string, string|list<string>> $headersOrSignature
     * @return array{status: int, body: array<string, mixed>}
     */
    public function handleWebhook(string $rawBody, string|array $headersOrSignature, ?int $nowTimestamp = null): array
    {
        $secret = trim((string) $this->config->get('payment_jamsrpay_webhook_secret'));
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
            return ['status' => 404, 'body' => ['error' => 'OpenCart order ID missing']];
        }

        $this->load->model('checkout/order');
        $orderInfo = $this->model_checkout_order->getOrder($orderId);
        if (!$orderInfo) {
            return ['status' => 404, 'body' => ['error' => 'Order not found']];
        }

        $expectedTotal = (float) $orderInfo['total'] * (float) ($orderInfo['currency_value'] ?? 1.0);
        GatewayHelper::assertOrderMatches($rec, number_format($expectedTotal, 2, '.', ''), (string) $orderInfo['currency_code'], null, (string) $orderId);

        $paidStatus = (int) ($this->config->get('payment_jamsrpay_paid_status_id') ?: 2);
        $failedStatus = (int) ($this->config->get('payment_jamsrpay_failed_status_id') ?: 7);
        $currentStatus = (int) ($orderInfo['order_status_id'] ?? 0);

        if ($rec['action'] === 'mark_paid') {
            if ($currentStatus === $paidStatus) {
                return ['status' => 200, 'body' => ['received' => true, 'idempotent' => true, 'order_id' => $orderId]];
            }
            $this->model_checkout_order->addHistory($orderId, $paidStatus, 'JamsrPay payment confirmed. Invoice: ' . $rec['invoice_id'], true);
        } elseif ($rec['action'] === 'mark_expired' && $currentStatus !== $paidStatus) {
            $this->model_checkout_order->addHistory($orderId, $failedStatus, 'JamsrPay invoice expired: ' . $rec['invoice_id']);
        }

        return ['status' => 200, 'body' => ['received' => true, 'action' => $rec['action'], 'order_id' => $orderId]];
    }

    private function makeClient(): JamsrPayClient
    {
        if ($this->clientOverride !== null) {
            return $this->clientOverride;
        }
        $opts = [];
        $env = trim((string) $this->config->get('payment_jamsrpay_environment'));
        if ($env !== '' && $env !== 'auto') {
            $opts['environment'] = $env;
        }
        $baseUrl = trim((string) $this->config->get('payment_jamsrpay_base_url'));
        if ($baseUrl !== '') {
            $opts['base_url'] = $baseUrl;
        }
        return GatewayHelper::makeClient((string) $this->config->get('payment_jamsrpay_api_key'), $opts);
    }
}
