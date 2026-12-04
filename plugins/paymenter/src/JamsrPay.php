<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\JamsrPay;

use App\Classes\Extension\GatewayExtension;
use App\Helpers\ExtensionHelper;
use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;
use JamsrPay\Exception\JamsrPayException;
use JamsrPay\JamsrPayClient;
use JamsrPayPluginCore\GatewayHelper;

class JamsrPay extends GatewayExtension
{
    private ?JamsrPayClient $clientOverride = null;

    public function __construct(array $config = [], ?JamsrPayClient $clientOverride = null)
    {
        parent::__construct($config);
        $this->clientOverride = $clientOverride;
    }

    public function boot(): void
    {
        Route::post('/extensions/jamsrpay/webhook', [$this, 'webhook'])
            ->name('extensions.gateways.jamsrpay.webhook')
            ->withoutMiddleware([\App\Http\Middleware\VerifyCsrfToken::class]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getConfig($values = []): array
    {
        return [
            [
                'name' => 'api_key',
                'label' => 'API Secret Key',
                'type' => 'password',
                'description' => 'JamsrPay secret key (apisec_live_* or apisec_test_*).',
                'required' => true,
            ],
            [
                'name' => 'webhook_secret',
                'label' => 'Webhook Signing Secret',
                'type' => 'password',
                'description' => 'JamsrPay webhook secret (whsec_live_* or whsec_test_*).',
                'required' => true,
            ],
            [
                'name' => 'environment',
                'label' => 'Environment',
                'type' => 'select',
                'default' => 'auto',
                'options' => [
                    'auto' => 'Auto-detect from API key prefix',
                    'production' => 'Production',
                    'sandbox' => 'Sandbox',
                ],
            ],
            [
                'name' => 'base_url',
                'label' => 'Custom API Base URL (Optional)',
                'type' => 'text',
                'required' => false,
            ],
        ];
    }

    public function pay(Invoice $invoice, $total): string
    {
        $redirectUrl = function_exists('route')
            ? route('invoices.show', $invoice)
            : '/invoices/' . $invoice->id;

        $checkout = GatewayHelper::createCheckoutIntent($this->makeClient(), [
            'plugin_prefix' => 'paymenter',
            'order_id' => (string) $invoice->id,
            'amount' => (string) $total,
            'currency' => (string) ($invoice->currency_code ?? 'USD'),
            'redirect_url' => $redirectUrl,
            'title' => 'Invoice #' . $invoice->id,
            'description' => 'Paymenter Invoice #' . $invoice->id,
        ]);

        return $checkout['checkout_url'];
    }

    public function webhook(Request $request): Response
    {
        $rawBody = (string) $request->getContent();
        $headers = [];
        if (isset($request->headers) && method_exists($request->headers, 'all')) {
            $headers = $request->headers->all();
        }
        if ($headers === [] && function_exists('getallheaders')) {
            $headers = (array) getallheaders();
        }
        if ($headers === []) {
            $headers = GatewayHelper::extractServerHeaders($_SERVER);
        }

        $res = $this->handleWebhookPayload($rawBody, $headers);
        return new Response(json_encode($res['body'], JSON_THROW_ON_ERROR), $res['status'], [
            'Content-Type' => 'application/json',
        ]);
    }

    /**
     * @param string|array<string, string|list<string>> $headersOrSignature
     * @param callable(int): ?object|null $invoiceFinder
     * @return array{status: int, body: array<string, mixed>}
     */
    public function handleWebhookPayload(
        string $rawBody,
        string|array $headersOrSignature,
        ?callable $invoiceFinder = null,
        ?int $nowTimestamp = null
    ): array {
        $secret = trim((string) $this->config('webhook_secret'));
        if ($secret === '') {
            return ['status' => 500, 'body' => ['error' => 'webhook_secret is not configured.']];
        }

        try {
            $rec = GatewayHelper::reconcileWebhook($this->makeClient(), $rawBody, $headersOrSignature, $secret, 300, $nowTimestamp);
        } catch (JamsrPayException $e) {
            return ['status' => 401, 'body' => ['error' => $e->getMessage()]];
        } catch (\Throwable $e) {
            return ['status' => 500, 'body' => ['error' => $e->getMessage()]];
        }

        $externalId = (string) ($rec['external_id'] ?? '');
        if ($externalId === '' || !ctype_digit($externalId)) {
            return ['status' => 404, 'body' => ['error' => 'Paymenter invoice external_id missing.']];
        }
        $invoiceId = (int) $externalId;

        $invoice = $invoiceFinder !== null ? $invoiceFinder($invoiceId) : Invoice::find($invoiceId);
        if (!$invoice) {
            return ['status' => 404, 'body' => ['error' => 'Paymenter invoice not found.']];
        }

        $expectedAmount = method_exists($invoice, 'remaining') ? (string) $invoice->remaining : (string) ($invoice->total ?? '0');
        $expectedCurrency = (string) ($invoice->currency_code ?? 'USD');

        try {
            GatewayHelper::assertOrderMatches($rec, $expectedAmount, $expectedCurrency, null, (string) $invoiceId);
        } catch (\Throwable $e) {
            return ['status' => 400, 'body' => ['error' => $e->getMessage()]];
        }

        if ($rec['action'] === 'mark_paid') {
            $amount = (float) ($rec['pricing_amount'] ?? $expectedAmount);
            ExtensionHelper::addPayment(
                $invoiceId,
                'JamsrPay',
                $amount,
                null,
                $rec['invoice_id']
            );
        }

        return [
            'status' => 200,
            'body' => ['received' => true, 'action' => $rec['action'], 'invoice_id' => $invoiceId],
        ];
    }

    private function makeClient(): JamsrPayClient
    {
        if ($this->clientOverride !== null) {
            return $this->clientOverride;
        }
        $options = [];
        $env = trim((string) $this->config('environment'));
        if ($env !== '' && $env !== 'auto') {
            $options['environment'] = $env;
        }
        $baseUrl = trim((string) $this->config('base_url'));
        if ($baseUrl !== '') {
            $options['base_url'] = $baseUrl;
        }
        return GatewayHelper::makeClient((string) $this->config('api_key'), $options);
    }
}
