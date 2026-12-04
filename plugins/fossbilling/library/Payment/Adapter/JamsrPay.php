<?php

declare(strict_types=1);

require_once __DIR__ . '/JamsrPay/bootstrap.php';

use JamsrPay\Exception\JamsrPayException;
use JamsrPay\JamsrPayClient;
use JamsrPayPluginCore\GatewayHelper;

class Payment_Adapter_JamsrPay extends Payment_AdapterAbstract implements FOSSBilling\InjectionAwareInterface
{
    protected ?\Pimple\Container $di = null;

    /** @var array<string, mixed> */
    private array $config;

    private ?JamsrPayClient $clientOverride;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(array $config = [], ?JamsrPayClient $clientOverride = null)
    {
        $this->config = $config;
        $this->clientOverride = $clientOverride;
    }

    public function setDi(\Pimple\Container $di): void
    {
        $this->di = $di;
    }

    public function getDi(): ?\Pimple\Container
    {
        return $this->di;
    }

    /**
     * @return array<string, mixed>
     */
    public static function getConfig(): array
    {
        return [
            'supports_one_time_payments' => true,
            'supports_subscriptions' => false,
            'description' => 'Accept USDT, USDC, BTC, ETH, SOL, TRX, BNB, LTC, and POL via JamsrPay.',
            'logo' => [
                'logo' => 'JamsrPay.png',
                'height' => '40px',
                'width' => '140px',
            ],
            'form' => [
                'api_key' => [
                    'password',
                    [
                        'label' => 'API Secret Key (apisec_live_* or apisec_test_*)',
                        'required' => true,
                    ],
                ],
                'webhook_secret' => [
                    'password',
                    [
                        'label' => 'Webhook Signing Secret (whsec_live_* or whsec_test_*)',
                        'required' => true,
                    ],
                ],
                'environment' => [
                    'select',
                    [
                        'multiOptions' => [
                            'auto' => 'Auto-detect from API key prefix',
                            'production' => 'Production',
                            'sandbox' => 'Sandbox',
                        ],
                        'label' => 'Environment',
                    ],
                ],
                'base_url' => [
                    'text',
                    [
                        'label' => 'Custom API Base URL (Optional)',
                        'required' => false,
                    ],
                ],
            ],
        ];
    }

    public function getHtml($api_admin, $invoice_id, $subscription): string
    {
        $invoice = $api_admin->invoice_get(['id' => $invoice_id]);
        $amount = (string) ($invoice['total'] ?? '0');
        $currency = (string) ($invoice['currency'] ?? 'USD');
        $returnUrl = (string) ($this->config['return_url'] ?? ('/invoice/' . ($invoice['hash'] ?? $invoice_id)));

        $checkout = GatewayHelper::createCheckoutIntent($this->makeClient(), [
            'plugin_prefix' => 'fossbilling',
            'order_id' => (string) $invoice_id,
            'amount' => $amount,
            'currency' => $currency,
            'redirect_url' => $returnUrl,
            'title' => 'Invoice #' . $invoice_id,
            'description' => 'FOSSBilling Invoice #' . $invoice_id,
        ]);

        $safeUrl = htmlspecialchars($checkout['checkout_url'], ENT_QUOTES, 'UTF-8');
        return '<form action="' . $safeUrl . '" method="get">'
            . '<button class="btn btn-primary" type="submit">Pay with Crypto (JamsrPay)</button>'
            . '</form>';
    }

    public function processTransaction($api_admin, $id, $data, $gateway_id): void
    {
        $secret = trim((string) ($this->config['webhook_secret'] ?? ''));
        if ($secret === '') {
            throw new \Payment_Exception('JamsrPay webhook_secret is not configured.');
        }

        $rawBody = (string) ($data['http_raw_post_data'] ?? file_get_contents('php://input'));
        $headers = is_array($data['headers'] ?? null)
            ? $data['headers']
            : GatewayHelper::extractServerHeaders($_SERVER);

        try {
            $nowTs = isset($data['_now_timestamp']) ? (int) $data['_now_timestamp'] : null;
            $rec = GatewayHelper::reconcileWebhook($this->makeClient(), $rawBody, $headers, $secret, 300, $nowTs);
        } catch (JamsrPayException $e) {
            throw new \Payment_Exception('JamsrPay webhook signature invalid: ' . $e->getMessage(), null, 401);
        }

        $tx = $api_admin->invoice_transaction_get(['id' => $id]);
        $invoiceId = $tx['invoice_id'] ?? ($rec['external_id'] !== null ? (int) $rec['external_id'] : null);
        if (!$invoiceId) {
            throw new \Payment_Exception('Unable to determine FOSSBilling invoice_id.');
        }

        $invoice = $api_admin->invoice_get(['id' => $invoiceId]);
        GatewayHelper::assertOrderMatches(
            $rec,
            (string) ($invoice['total'] ?? '0'),
            (string) ($invoice['currency'] ?? 'USD'),
            null,
            (string) $invoiceId
        );

        $txData = [
            'id' => $id,
            'invoice_id' => $invoiceId,
            'txn_id' => $rec['invoice_id'],
            'txn_status' => $rec['invoice_status'],
            'amount' => (float) ($rec['pricing_amount'] ?? ($invoice['total'] ?? '0')),
            'currency' => (string) ($rec['pricing_currency'] ?? ($invoice['currency'] ?? 'USD')),
            'type' => 'payment',
        ];

        if ($rec['action'] === 'mark_paid') {
            if (($tx['status'] ?? '') === 'processed') {
                return;
            }
            $txData['status'] = 'complete';
            $api_admin->invoice_transaction_update($txData);

            $bd = [
                'id' => $invoiceId,
                'amount' => $txData['amount'],
                'description' => 'JamsrPay crypto payment ' . $rec['invoice_id'],
                'type' => 'transaction',
                'rel_id' => $id,
            ];
            if ($this->isIpnDuplicate($api_admin, $rec['invoice_id'])) {
                return;
            }
            $api_admin->client_balance_add_funds($bd);
            $api_admin->invoice_mark_as_paid(['id' => $invoiceId, 'execute' => true]);
            $api_admin->invoice_transaction_update(['id' => $id, 'status' => 'processed']);
        } elseif ($rec['action'] === 'mark_confirming') {
            $txData['status'] = 'pending';
            $api_admin->invoice_transaction_update($txData);
        } elseif ($rec['action'] === 'mark_expired') {
            $txData['status'] = 'error';
            $api_admin->invoice_transaction_update($txData);
        }
    }

    private function isIpnDuplicate($api_admin, string $txnId): bool
    {
        if (!method_exists($api_admin, 'invoice_transaction_get_list')) {
            return false;
        }
        $list = $api_admin->invoice_transaction_get_list(['txn_id' => $txnId, 'status' => 'processed']);
        return !empty($list['list']);
    }

    private function makeClient(): JamsrPayClient
    {
        if ($this->clientOverride !== null) {
            return $this->clientOverride;
        }
        $options = [];
        $env = trim((string) ($this->config['environment'] ?? 'auto'));
        if ($env !== '' && $env !== 'auto') {
            $options['environment'] = $env;
        }
        $baseUrl = trim((string) ($this->config['base_url'] ?? ''));
        if ($baseUrl !== '') {
            $options['base_url'] = $baseUrl;
        }
        return GatewayHelper::makeClient((string) ($this->config['api_key'] ?? ''), $options);
    }
}
