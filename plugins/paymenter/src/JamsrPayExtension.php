<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\JamsrPay;

use App\Classes\Extension\GatewayExtension;
use App\Helpers\ExtensionHelper;
use Illuminate\Http\Request;
use JamsrPay\Exception\JamsrPayException;
use JamsrPay\JamsrPayClient;
use JamsrPayPluginCore\GatewayHelper;
use JamsrPayPluginCore\SdkBootstrap;

if (is_file(__DIR__ . '/../vendor/autoload.php')) {
    require_once __DIR__ . '/../vendor/autoload.php';
}
if (!class_exists(GatewayHelper::class)) {
    $dir = __DIR__;
    for ($i = 0; $i < 6; $i++) {
        if (is_file($dir . '/_shared/php/src/SdkBootstrap.php')) {
            require_once $dir . '/_shared/php/src/SdkBootstrap.php';
            SdkBootstrap::register(dirname(__DIR__));
            break;
        }
        if (is_file($dir . '/vendor/jamsrpay/plugin-core/src/SdkBootstrap.php')) {
            require_once $dir . '/vendor/jamsrpay/plugin-core/src/SdkBootstrap.php';
            SdkBootstrap::register(dirname(__DIR__));
            break;
        }
        $parent = dirname($dir);
        if ($parent === $dir) {
            break;
        }
        $dir = $parent;
    }
}

class JamsrPayExtension extends GatewayExtension
{
    private ?JamsrPayClient $clientOverride = null;

    public function __construct(array $config = [], ?JamsrPayClient $clientOverride = null)
    {
        parent::__construct($config);
        $this->clientOverride = $clientOverride;
    }

    public function getConfig($values = []): array
    {
        return [
            [
                'name' => 'api_key',
                'label' => 'API Secret Key',
                'type' => 'text',
                'description' => 'Your JamsrPay API secret key (apisec_live_* or apisec_test_*).',
                'required' => true,
            ],
            [
                'name' => 'webhook_secret',
                'label' => 'Webhook Signing Secret',
                'type' => 'text',
                'description' => 'Your JamsrPay webhook secret (whsec_live_* or whsec_test_*).',
                'required' => true,
            ],
            [
                'name' => 'environment',
                'label' => 'Environment',
                'type' => 'select',
                'default' => 'auto',
                'options' => [
                    'auto' => 'Auto-detect from API key',
                    'production' => 'Production',
                    'sandbox' => 'Sandbox',
                ],
            ],
            [
                'name' => 'custom_base_url',
                'label' => 'Custom API Base URL (Optional)',
                'type' => 'text',
                'required' => false,
            ],
        ];
    }

    public function pay($invoice, $total): string
    {
        $currencyCode = is_object($invoice) && isset($invoice->currency_code)
            ? (string) $invoice->currency_code
            : (string) ($invoice->currency->code ?? 'USD');
        $invoiceId = (string) $invoice->id;
        $redirectUrl = function_exists('route') ? route('invoices.show', $invoice) : '';

        $checkout = GatewayHelper::createCheckoutIntent($this->makeClient(), [
            'plugin_prefix' => 'paymenter',
            'order_id' => $invoiceId,
            'amount' => (string) $total,
            'currency' => $currencyCode,
            'redirect_url' => $redirectUrl,
            'title' => 'Invoice #' . $invoiceId,
            'description' => 'Paymenter Invoice #' . $invoiceId,
        ]);

        return $checkout['checkout_url'];
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function handleWebhook(
        string $rawBody,
        array $headers,
        callable $invoiceResolver,
        ?int $nowTimestamp = null
    ): array {
        $secret = trim((string) ($this->config['webhook_secret'] ?? ''));
        if ($secret === '') {
            return ['status' => 500, 'body' => ['error' => 'webhook_secret not configured']];
        }

        try {
            $rec = GatewayHelper::reconcileWebhook($this->makeClient(), $rawBody, $headers, $secret, 300, $nowTimestamp);
        } catch (JamsrPayException $e) {
            return ['status' => 401, 'body' => ['error' => $e->getMessage()]];
        } catch (\Throwable $e) {
            return ['status' => 500, 'body' => ['error' => $e->getMessage()]];
        }

        $invoiceId = (string) ($rec['external_id'] ?? '');
        $invoice = $invoiceId !== '' ? $invoiceResolver($invoiceId) : null;
        if (!$invoice) {
            return ['status' => 404, 'body' => ['error' => 'Paymenter invoice not found']];
        }

        try {
            $expectedCurrency = (string) ($invoice->currency_code ?? ($invoice->currency->code ?? 'USD'));
            GatewayHelper::assertOrderMatches($rec, (string) $invoice->remaining, $expectedCurrency, null, $invoiceId);
        } catch (\Throwable $e) {
            return ['status' => 400, 'body' => ['error' => $e->getMessage()]];
        }

        if ($rec['action'] === 'mark_paid') {
            $amount = (float) ($rec['pricing_amount'] ?? $invoice->remaining);
            ExtensionHelper::addPayment((int) $invoice->id, 'JamsrPay', $amount, null, $rec['invoice_id']);
        }

        return ['status' => 200, 'body' => ['received' => true, 'action' => $rec['action'], 'invoice_id' => $invoiceId]];
    }

    public function webhook(Request $request)
    {
        $res = $this->handleWebhook(
            (string) $request->getContent(),
            $request->headers->all(),
            static fn(string $id) => class_exists(\App\Models\Invoice::class) ? \App\Models\Invoice::find($id) : null
        );
        return response()->json($res['body'], $res['status']);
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
