<?php

declare(strict_types=1);

use FOSSBilling\InjectionAwareInterface;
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

class Payment_Adapter_JamsrPay implements InjectionAwareInterface
{
    private array $config;
    protected ?\Pimple\Container $di = null;
    private ?JamsrPayClient $clientOverride = null;

    public function __construct(array $config, ?JamsrPayClient $clientOverride = null)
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

    public static function getConfig(): array
    {
        return [
            'supports_one_time_payments' => true,
            'supports_subscriptions' => false,
            'description' => 'Accept crypto payments (USDT, USDC, BTC, ETH, SOL, TRX, BNB, LTC, POL) with JamsrPay.',
            'logo' => [
                'logo' => 'JamsrPay.png',
                'height' => '45px',
                'width' => '45px',
            ],
            'form' => [
                'api_key' => [
                    'password',
                    [
                        'label' => 'API Secret Key (apisec_live_* / apisec_test_*)',
                        'required' => true,
                    ],
                ],
                'webhook_secret' => [
                    'password',
                    [
                        'label' => 'Webhook Signing Secret (whsec_live_* / whsec_test_*)',
                        'required' => true,
                    ],
                ],
                'environment' => [
                    'select',
                    [
                        'multiOptions' => [
                            'auto' => 'Auto-detect from API key',
                            'production' => 'Production',
                            'sandbox' => 'Sandbox',
                        ],
                        'label' => 'Environment',
                    ],
                ],
                'custom_base_url' => [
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
        $returnUrl = (string) ($this->config['return_url'] ?? '');

        $checkout = GatewayHelper::createCheckoutIntent($this->makeClient(), [
            'plugin_prefix' => 'fossbilling',
            'order_id' => (string) $invoice_id,
            'amount' => $amount,
            'currency' => $currency,
            'redirect_url' => $returnUrl,
            'title' => 'Invoice #' . ($invoice['serie_nr'] ?? $invoice_id),
            'description' => 'FOSSBilling Invoice #' . $invoice_id,
        ]);

        $safeUrl = htmlspecialchars($checkout['checkout_url'], ENT_QUOTES, 'UTF-8');
        return '<p>You will be redirected to JamsrPay to complete payment.</p>'
            . '<form action="' . $safeUrl . '" method="get">'
            . '<button class="btn btn-primary" type="submit">Pay with Crypto (JamsrPay)</button>'
            . '</form>';
    }

    /**
     * @return array{status: string, invoice_id: int, txn_id: string, action: string}
     */
    public function processTransaction($api_admin, $id, $data, $gateway_id): array
    {
        $secret = trim((string) ($this->config['webhook_secret'] ?? ''));
        if ($secret === '') {
            throw new \Payment_Exception('JamsrPay webhook_secret is not configured.');
        }

        $rawBody = (string) ($data['http_raw_post_data'] ?? file_get_contents('php://input'));
        $server = is_array($data['server'] ?? null) ? $data['server'] : $_SERVER;
        $headers = GatewayHelper::extractServerHeaders($server);

        try {
            $nowTs = isset($data['now_timestamp']) ? (int) $data['now_timestamp'] : null;
            $rec = GatewayHelper::reconcileWebhook($this->makeClient(), $rawBody, $headers, $secret, 300, $nowTs);
        } catch (JamsrPayException $e) {
            throw new \Payment_Exception('Webhook verification failed: ' . $e->getMessage());
        }

        $invoiceId = !empty($rec['external_id']) && ctype_digit((string) $rec['external_id'])
            ? (int) $rec['external_id']
            : 0;
        if ($invoiceId <= 0) {
            throw new \Payment_Exception('Invoice ID missing on reconciled JamsrPay invoice.');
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
            'amount' => (float) ($rec['pricing_amount'] ?? ($invoice['total'] ?? 0)),
            'currency' => (string) ($invoice['currency'] ?? 'USD'),
            'status' => $rec['action'] === 'mark_paid' ? 'processed' : ($rec['action'] === 'mark_expired' ? 'error' : 'received'),
            'txn_status' => $rec['invoice_status'],
            'type' => 'payment',
        ];
        $api_admin->invoice_transaction_update($txData);

        if ($rec['action'] === 'mark_paid' && ($invoice['status'] ?? '') !== 'paid') {
            $api_admin->invoice_mark_as_paid(['id' => $invoiceId, 'execute' => true]);
        }

        return [
            'status' => $txData['status'],
            'invoice_id' => $invoiceId,
            'txn_id' => $rec['invoice_id'],
            'action' => $rec['action'],
        ];
    }

    private function makeClient(): JamsrPayClient
    {
        if ($this->clientOverride !== null) {
            return $this->clientOverride;
        }
        $opts = [];
        $env = trim((string) ($this->config['environment'] ?? 'auto'));
        if ($env !== '' && $env !== 'auto') {
            $opts['environment'] = $env;
        }
        $baseUrl = trim((string) ($this->config['custom_base_url'] ?? ''));
        if ($baseUrl !== '') {
            $opts['base_url'] = $baseUrl;
        }
        return GatewayHelper::makeClient((string) ($this->config['api_key'] ?? ''), $opts);
    }
}
