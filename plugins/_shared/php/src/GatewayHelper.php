<?php

declare(strict_types=1);

namespace JamsrPayPluginCore;

use JamsrPay\Enum\AssetId;
use JamsrPay\Enum\FiatCurrencyId;
use JamsrPay\Exception\WebhookException;
use JamsrPay\JamsrPayClient;
use JamsrPay\Webhooks\Webhook;

/**
 * Shared production gateway logic used by JamsrPay PHP commerce/billing plugins:
 * currency & decimal formatting, idempotent PaymentIntent creation, raw-body
 * webhook verification, and authoritative GET /v1/invoices/{id} reconciliation.
 */
final class GatewayHelper
{
    public static function makeClient(string $apiKey, array $options = []): JamsrPayClient
    {
        $cleanKey = trim($apiKey);
        $opts = [];
        if (isset($options['environment']) && is_string($options['environment']) && trim($options['environment']) !== '') {
            $opts['environment'] = trim($options['environment']);
        }
        if (isset($options['base_url']) && is_string($options['base_url']) && trim($options['base_url']) !== '') {
            $opts['baseUrl'] = trim($options['base_url']);
        }
        if (isset($options['baseUrl']) && is_string($options['baseUrl']) && trim($options['baseUrl']) !== '') {
            $opts['baseUrl'] = trim($options['baseUrl']);
        }
        if (isset($options['timeout_seconds'])) {
            $opts['timeoutSeconds'] = (float) $options['timeout_seconds'];
        }
        return new JamsrPayClient($cleanKey, $opts);
    }

    public static function resolveCurrency(string $currency): FiatCurrencyId|AssetId
    {
        $upper = strtoupper(trim($currency));
        $resolved = FiatCurrencyId::tryFrom($upper) ?? AssetId::tryFrom($upper);
        if ($resolved === null) {
            $supported = implode(', ', array_merge(
                array_map(static fn(FiatCurrencyId $c): string => $c->value, FiatCurrencyId::cases()),
                array_map(static fn(AssetId $a): string => $a->value, AssetId::cases()),
            ));
            throw new \InvalidArgumentException(
                "Unsupported JamsrPay pricing currency '{$currency}'. Supported currencies: {$supported}."
            );
        }
        return $resolved;
    }

    public static function isSupportedCurrency(string $currency): bool
    {
        $upper = strtoupper(trim($currency));
        return FiatCurrencyId::tryFrom($upper) !== null || AssetId::tryFrom($upper) !== null;
    }

    public static function formatAmount(string|int|float $amount, int $maxDecimals = 8): string
    {
        if (is_int($amount)) {
            if ($amount <= 0) {
                throw new \InvalidArgumentException('Order amount must be greater than zero.');
            }
            return (string) $amount;
        }

        if (is_float($amount)) {
            if (!is_finite($amount) || $amount <= 0.0) {
                throw new \InvalidArgumentException('Order amount must be a positive finite number.');
            }
            $str = number_format($amount, $maxDecimals, '.', '');
        } else {
            $str = trim($amount);
            if ($str === '' || preg_match('/^\d+(\.\d+)?$/', $str) !== 1) {
                throw new \InvalidArgumentException("Invalid decimal amount '{$amount}'.");
            }
        }

        if (str_contains($str, '.')) {
            $str = rtrim(rtrim($str, '0'), '.');
        }
        $str = ltrim($str, '0');
        if ($str === '' || str_starts_with($str, '.')) {
            $str = '0' . $str;
        }

        if (self::compareDecimal($str, '0') <= 0) {
            throw new \InvalidArgumentException('Order amount must be greater than zero.');
        }

        return $str;
    }

    /**
     * Pure string decimal comparison returning -1, 0, or 1 without float drift or bcmath.
     */
    public static function compareDecimal(string $a, string $b): int
    {
        [$aInt, $aFrac] = self::splitDecimal($a);
        [$bInt, $bFrac] = self::splitDecimal($b);

        $intLen = max(strlen($aInt), strlen($bInt));
        $aIntPadded = str_pad($aInt, $intLen, '0', STR_PAD_LEFT);
        $bIntPadded = str_pad($bInt, $intLen, '0', STR_PAD_LEFT);
        if ($aIntPadded !== $bIntPadded) {
            return $aIntPadded < $bIntPadded ? -1 : 1;
        }

        $fracLen = max(strlen($aFrac), strlen($bFrac));
        $aFracPadded = str_pad($aFrac, $fracLen, '0', STR_PAD_RIGHT);
        $bFracPadded = str_pad($bFrac, $fracLen, '0', STR_PAD_RIGHT);
        if ($aFracPadded !== $bFracPadded) {
            return $aFracPadded < $bFracPadded ? -1 : 1;
        }

        return 0;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private static function splitDecimal(string $val): array
    {
        $clean = trim($val);
        if (preg_match('/^\d+(\.\d+)?$/', $clean) !== 1) {
            throw new \InvalidArgumentException("Invalid decimal string '{$val}'.");
        }
        $parts = explode('.', $clean, 2);
        $int = ltrim($parts[0], '0');
        $frac = isset($parts[1]) ? rtrim($parts[1], '0') : '';
        return [$int === '' ? '0' : $int, $frac];
    }

    public static function buildIdempotencyKey(
        string $pluginPrefix,
        string $orderId,
        string $amount,
        string $currency,
        string $extra = ''
    ): string {
        $fingerprint = hash('sha256', "{$orderId}|{$amount}|{$currency}|{$extra}");
        $cleanOrder = preg_replace('/[^a-zA-Z0-9._-]/', '_', $orderId) ?: 'order';
        return substr("{$pluginPrefix}_{$cleanOrder}_" . substr($fingerprint, 0, 20), 0, 200);
    }

    /**
     * @param array{
     *   plugin_prefix: string,
     *   order_id: string,
     *   amount: string|int|float,
     *   currency: string,
     *   redirect_url?: string|null,
     *   title?: string|null,
     *   description?: string|null,
     *   idempotency_salt?: string
     * } $params
     * @return array{payment_intent_id: string, checkout_url: string, pricing_amount: string, pricing_currency: string, raw: array<string, mixed>}
     */
    public static function createCheckoutIntent(JamsrPayClient $client, array $params): array
    {
        $amount = self::formatAmount($params['amount']);
        $currency = self::resolveCurrency((string) $params['currency']);
        $orderId = (string) $params['order_id'];
        $prefix = (string) $params['plugin_prefix'];
        $idempotencyKey = self::buildIdempotencyKey(
            $prefix,
            $orderId,
            $amount,
            $currency->value,
            (string) ($params['idempotency_salt'] ?? '')
        );

        $payload = [
            'pricing_amount' => $amount,
            'pricing_currency' => $currency,
            'external_id' => $orderId,
        ];
        if (!empty($params['redirect_url'])) {
            $payload['redirect_url'] = (string) $params['redirect_url'];
        }
        if (!empty($params['title'])) {
            $payload['payment_title'] = (string) $params['title'];
        }
        if (!empty($params['description'])) {
            $payload['description'] = (string) $params['description'];
        }

        $intent = $client->paymentIntents->create($payload, ['idempotency_key' => $idempotencyKey]);
        $intentId = (string) ($intent['id'] ?? '');
        $checkoutUrl = (string) ($intent['checkout_url'] ?? '');
        if ($intentId === '' || $checkoutUrl === '') {
            throw new \RuntimeException('JamsrPay API returned PaymentIntent missing id or checkout_url.');
        }

        return [
            'payment_intent_id' => $intentId,
            'checkout_url' => $checkoutUrl,
            'pricing_amount' => $amount,
            'pricing_currency' => $currency->value,
            'raw' => $intent,
        ];
    }

    /**
     * Verifies Webhook-Signature against exact raw body and fetches the authoritative
     * GET /v1/invoices/{invoice_id} record to obtain payment_intent_id, external_id,
     * pricing currency/amount, and settlement status.
     *
     * @param string|array<string, string|list<string>> $headersOrSignature
     * @return array{
     *   event_type: string,
     *   action: 'mark_paid'|'mark_confirming'|'mark_expired'|'created'|'noop',
     *   invoice_id: string,
     *   store_id: string,
     *   payment_intent_id: ?string,
     *   external_id: ?string,
     *   invoice_status: string,
     *   additional_status: ?string,
     *   pricing_currency: ?string,
     *   pricing_amount: ?string,
     *   paid_amount: ?string,
     *   paid_currency: ?string,
     *   asset_id: ?string,
     *   network_id: ?string,
     *   tx_hashes: list<string>,
     *   invoice: array<string, mixed>,
     *   event: array<string, mixed>
     * }
     */
    public static function reconcileWebhook(
        JamsrPayClient $client,
        string $rawBody,
        string|array $headersOrSignature,
        string $webhookSecret,
        int $toleranceSeconds = Webhook::DEFAULT_TOLERANCE_SECONDS,
        ?int $nowTimestamp = null
    ): array {
        $event = Webhook::constructEvent($rawBody, $headersOrSignature, $webhookSecret, $toleranceSeconds, $nowTimestamp);
        $eventType = (string) $event['type'];
        $data = is_array($event['data'] ?? null) ? $event['data'] : [];
        $invoiceId = trim((string) ($data['invoice_id'] ?? ''));
        if ($invoiceId === '') {
            throw new WebhookException('Webhook event payload missing data.invoice_id.', WebhookException::PAYLOAD_INVALID);
        }

        $invoice = $client->invoices->get($invoiceId);
        $eventStoreId = (string) ($data['store_id'] ?? '');
        $invoiceStoreId = (string) ($invoice['store_id'] ?? '');
        if ($eventStoreId !== '' && $invoiceStoreId !== '' && $eventStoreId !== $invoiceStoreId) {
            throw new WebhookException(
                "Webhook store_id '{$eventStoreId}' does not match authoritative invoice store_id '{$invoiceStoreId}'.",
                WebhookException::PAYLOAD_INVALID
            );
        }

        $pi = is_array($invoice['payment_intent'] ?? null) ? $invoice['payment_intent'] : [];
        $paymentIntentId = isset($pi['id']) && $pi['id'] !== '' ? (string) $pi['id'] : null;
        $externalId = isset($pi['external_id']) && $pi['external_id'] !== '' ? (string) $pi['external_id'] : null;

        $invoiceStatus = (string) ($invoice['status'] ?? ($data['status'] ?? ''));
        $additionalStatus = $invoice['additional_status'] ?? ($data['additional_status'] ?? null);
        $additionalStatus = $additionalStatus !== null ? (string) $additionalStatus : null;

        $amounts = is_array($invoice['amounts'] ?? null) ? $invoice['amounts'] : [];
        $pricing = is_array($amounts['pricing'] ?? null) ? $amounts['pricing'] : [];
        $paid = is_array($amounts['paid'] ?? null) ? $amounts['paid'] : ($data['paid_amount'] ?? []);
        $paid = is_array($paid) ? $paid : [];

        $txHashes = [];
        if (isset($invoice['transactions']) && is_array($invoice['transactions'])) {
            foreach ($invoice['transactions'] as $tx) {
                if (is_array($tx) && isset($tx['transaction_id']['hash']) && is_string($tx['transaction_id']['hash'])) {
                    $txHashes[] = $tx['transaction_id']['hash'];
                }
            }
        }

        $action = 'noop';
        if ($eventType === 'invoice.paid' && $invoiceStatus === 'PAID') {
            $action = 'mark_paid';
        } elseif ($eventType === 'invoice.payment_detected' || $eventType === 'invoice.confirmation_started' || ($eventType === 'invoice.paid' && $invoiceStatus === 'CONFIRMING')) {
            $action = 'mark_confirming';
        } elseif ($eventType === 'invoice.expired' && $invoiceStatus === 'EXPIRED') {
            $action = 'mark_expired';
        } elseif ($eventType === 'invoice.created') {
            $action = 'created';
        }

        return [
            'event_type' => $eventType,
            'action' => $action,
            'invoice_id' => $invoiceId,
            'store_id' => $invoiceStoreId !== '' ? $invoiceStoreId : $eventStoreId,
            'payment_intent_id' => $paymentIntentId,
            'external_id' => $externalId,
            'invoice_status' => $invoiceStatus,
            'additional_status' => $additionalStatus,
            'pricing_currency' => isset($pricing['currency']) ? (string) $pricing['currency'] : null,
            'pricing_amount' => isset($pricing['formatted']) ? (string) $pricing['formatted'] : null,
            'paid_amount' => isset($paid['formatted']) ? (string) $paid['formatted'] : null,
            'paid_currency' => isset($paid['currency']) ? (string) $paid['currency'] : (isset($invoice['asset_id']) ? (string) $invoice['asset_id'] : null),
            'asset_id' => isset($invoice['asset_id']) ? (string) $invoice['asset_id'] : null,
            'network_id' => isset($invoice['network_id']) ? (string) $invoice['network_id'] : null,
            'tx_hashes' => $txHashes,
            'invoice' => $invoice,
            'event' => $event,
        ];
    }

    /**
     * Verifies authoritative invoice payment intent, external ID, pricing currency, and pricing amount
     * match the local order before fulfilling payment.
     *
     * @param array<string, mixed> $reconciled
     */
    public static function assertOrderMatches(
        array $reconciled,
        string|int|float $expectedAmount,
        string $expectedCurrency,
        ?string $expectedPaymentIntentId = null,
        ?string $expectedExternalId = null
    ): void {
        if ($expectedPaymentIntentId !== null && $expectedPaymentIntentId !== '') {
            $actualPi = (string) ($reconciled['payment_intent_id'] ?? '');
            if ($actualPi === '' || !hash_equals($expectedPaymentIntentId, $actualPi)) {
                throw new \RuntimeException(
                    "PaymentIntent mismatch: expected '{$expectedPaymentIntentId}', got '{$actualPi}'."
                );
            }
        }

        if ($expectedExternalId !== null && $expectedExternalId !== '') {
            $actualExt = (string) ($reconciled['external_id'] ?? '');
            if ($actualExt === '' || !hash_equals($expectedExternalId, $actualExt)) {
                throw new \RuntimeException(
                    "External order ID mismatch: expected '{$expectedExternalId}', got '{$actualExt}'."
                );
            }
        }

        $pricingCurrency = strtoupper((string) ($reconciled['pricing_currency'] ?? ''));
        $normExpectedCurrency = strtoupper(trim($expectedCurrency));
        if ($pricingCurrency !== '' && $pricingCurrency !== $normExpectedCurrency) {
            throw new \RuntimeException(
                "Currency mismatch: expected '{$normExpectedCurrency}', got '{$pricingCurrency}'."
            );
        }

        $pricingAmount = $reconciled['pricing_amount'] ?? null;
        if (is_string($pricingAmount) && $pricingAmount !== '') {
            $normExpected = self::formatAmount($expectedAmount);
            if (self::compareDecimal($pricingAmount, $normExpected) < 0) {
                throw new \RuntimeException(
                    "Underpaid pricing amount: expected >= {$normExpected}, got {$pricingAmount}."
                );
            }
        }
    }

    /**
     * Extracts normalized HTTP headers from PHP $_SERVER superglobals or header array.
     *
     * @param array<string, mixed> $server
     * @return array<string, string>
     */
    public static function extractServerHeaders(array $server): array
    {
        $headers = [];
        foreach ($server as $k => $v) {
            if (!is_string($k) || !is_string($v)) {
                continue;
            }
            if (str_starts_with($k, 'HTTP_')) {
                $name = str_replace('_', '-', substr($k, 5));
                $headers[$name] = $v;
            } elseif (in_array($k, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true)) {
                $name = str_replace('_', '-', $k);
                $headers[$name] = $v;
            }
        }
        return $headers;
    }

    /**
     * Checks live credentials by hitting GET /v1/assets.
     *
     * @return array{ok: bool, asset_count: int, environment: string, error?: string}
     */
    public static function testConnection(JamsrPayClient $client): array
    {
        try {
            $assets = $client->assets->list();
            return [
                'ok' => true,
                'asset_count' => count($assets),
                'environment' => $client->environment,
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'asset_count' => 0,
                'environment' => $client->environment,
                'error' => $e->getMessage(),
            ];
        }
    }
}
