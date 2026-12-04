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

class Jamsrpay extends NonmerchantGateway
{
    private array $meta = [];
    private ?string $currency = null;
    private ?JamsrPayClient $clientOverride = null;

    public function __construct(?JamsrPayClient $clientOverride = null)
    {
        $this->clientOverride = $clientOverride;
        $configPath = __DIR__ . DIRECTORY_SEPARATOR . 'config.json';
        if (is_file($configPath) && method_exists($this, 'loadConfig')) {
            $this->loadConfig($configPath);
        }
        if (class_exists('Loader')) {
            Loader::loadComponents($this, ['Input']);
        }
        if (class_exists('Language')) {
            Language::loadLang('jamsrpay', null, __DIR__ . DIRECTORY_SEPARATOR . 'language' . DIRECTORY_SEPARATOR);
        }
    }

    public function setCurrency($currency): void
    {
        $this->currency = (string) $currency;
    }

    public function getSettings(array $meta): string
    {
        $this->view = $this->makeView('settings', 'default', str_replace(ROOTWEBDIR, '', __DIR__) . DIRECTORY_SEPARATOR);
        if (class_exists('Loader')) {
            Loader::loadHelpers($this, ['Form', 'Html']);
        }
        $this->view->set('meta', $meta);
        return $this->view->fetch();
    }

    public function editSettings(array $meta): array
    {
        $rules = [
            'api_key' => [
                'empty' => [
                    'rule' => 'isEmpty',
                    'negate' => true,
                    'message' => Language::_('Jamsrpay.!error.api_key.empty', true),
                ],
            ],
            'webhook_secret' => [
                'empty' => [
                    'rule' => 'isEmpty',
                    'negate' => true,
                    'message' => Language::_('Jamsrpay.!error.webhook_secret.empty', true),
                ],
            ],
        ];
        $this->Input->setRules($rules);
        $this->Input->validates($meta);
        return $meta;
    }

    public function encryptableFields(): array
    {
        return ['api_key', 'webhook_secret'];
    }

    public function setMeta(?array $meta = null): void
    {
        $this->meta = $meta ?? [];
    }

    public function buildProcess(array $contact_info, $amount, ?array $invoice_amounts = null, ?array $options = null): string
    {
        $clientId = (string) ($contact_info['client_id'] ?? '');
        $currency = (string) ($this->currency ?? ($options['currency'] ?? 'USD'));
        $serializedInvoices = $this->serializeInvoices($invoice_amounts);
        $externalId = 'blesta_' . $clientId . ($serializedInvoices !== '' ? '_' . $serializedInvoices : '');

        $checkout = GatewayHelper::createCheckoutIntent($this->makeClient(), [
            'plugin_prefix' => 'blesta',
            'order_id' => $externalId,
            'amount' => (string) $amount,
            'currency' => $currency,
            'redirect_url' => (string) ($options['return_url'] ?? ''),
            'title' => (string) ($options['description'] ?? ('Blesta Payment #' . $clientId)),
            'idempotency_salt' => $serializedInvoices,
        ]);

        $this->view = $this->makeView('process', 'default', str_replace(ROOTWEBDIR, '', __DIR__) . DIRECTORY_SEPARATOR);
        if (class_exists('Loader')) {
            Loader::loadHelpers($this, ['Form', 'Html']);
        }
        $this->view->set('post_to', $checkout['checkout_url']);
        return $this->view->fetch();
    }

    public function validate(array $get, array $post, ?string $rawBodyOverride = null, ?array $headersOverride = null, ?int $nowTimestamp = null): array
    {
        $secret = trim((string) ($this->meta['webhook_secret'] ?? ''));
        $rawBody = $rawBodyOverride ?? (string) file_get_contents('php://input');
        $headers = $headersOverride ?? GatewayHelper::extractServerHeaders($_SERVER);

        try {
            $rec = GatewayHelper::reconcileWebhook($this->makeClient(), $rawBody, $headers, $secret, 300, $nowTimestamp);
        } catch (JamsrPayException $e) {
            $this->Input->setErrors($this->getCommonError('invalid'));
            return [
                'client_id' => null,
                'amount' => 0,
                'currency' => null,
                'invoices' => null,
                'status' => 'error',
                'transaction_id' => null,
                'parent_transaction_id' => null,
            ];
        }

        [$clientId, $invoices] = $this->parseExternalId((string) ($rec['external_id'] ?? ''));
        $status = match ($rec['action']) {
            'mark_paid' => 'approved',
            'mark_confirming', 'created' => 'pending',
            'mark_expired' => 'declined',
            default => 'pending',
        };

        return [
            'client_id' => $clientId,
            'amount' => (float) ($rec['pricing_amount'] ?? 0),
            'currency' => $rec['pricing_currency'] ?? $this->currency,
            'invoices' => $invoices,
            'status' => $status,
            'reference_id' => $rec['payment_intent_id'],
            'transaction_id' => $rec['invoice_id'],
            'parent_transaction_id' => null,
        ];
    }

    public function success(array $get, array $post): array
    {
        return [
            'client_id' => $get['client_id'] ?? null,
            'amount' => null,
            'currency' => null,
            'invoices' => null,
            'status' => 'pending',
            'transaction_id' => null,
            'parent_transaction_id' => null,
        ];
    }

    /**
     * @return array{0: ?string, 1: ?array<int, array{id: int, amount: float}>}
     */
    private function parseExternalId(string $externalId): array
    {
        if (!str_starts_with($externalId, 'blesta_')) {
            return [null, null];
        }
        $parts = explode('_', substr($externalId, 7), 2);
        $clientId = $parts[0] !== '' ? $parts[0] : null;
        $invoices = isset($parts[1]) && $parts[1] !== '' ? $this->unserializeInvoices($parts[1]) : null;
        return [$clientId, $invoices];
    }

    private function serializeInvoices(?array $invoiceAmounts): string
    {
        if (!$invoiceAmounts) {
            return '';
        }
        $pairs = [];
        foreach ($invoiceAmounts as $inv) {
            $pairs[] = $inv['id'] . '=' . $inv['amount'];
        }
        return implode('|', $pairs);
    }

    /**
     * @return list<array{id: int, amount: float}>
     */
    private function unserializeInvoices(string $encoded): array
    {
        $invoices = [];
        foreach (explode('|', $encoded) as $pair) {
            $kv = explode('=', $pair, 2);
            if (count($kv) === 2 && ctype_digit($kv[0])) {
                $invoices[] = ['id' => (int) $kv[0], 'amount' => (float) $kv[1]];
            }
        }
        return $invoices;
    }

    private function makeClient(): JamsrPayClient
    {
        if ($this->clientOverride !== null) {
            return $this->clientOverride;
        }
        $opts = [];
        $env = trim((string) ($this->meta['environment'] ?? 'auto'));
        if ($env !== '' && $env !== 'auto') {
            $opts['environment'] = $env;
        }
        $baseUrl = trim((string) ($this->meta['custom_base_url'] ?? ''));
        if ($baseUrl !== '') {
            $opts['base_url'] = $baseUrl;
        }
        return GatewayHelper::makeClient((string) ($this->meta['api_key'] ?? ''), $opts);
    }
}
