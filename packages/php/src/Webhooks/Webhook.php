<?php

declare(strict_types=1);

namespace JamsrPay\Webhooks;

use JamsrPay\Exception\ConfigException;
use JamsrPay\Exception\WebhookException;

final class Webhook
{
    public const DEFAULT_TOLERANCE_SECONDS = 300;

    private const VALID_EVENT_TYPES = [
        'invoice.created' => true,
        'invoice.payment_detected' => true,
        'invoice.confirmation_started' => true,
        'invoice.paid' => true,
        'invoice.expired' => true,
    ];

    /**
     * @param string|array<string, string|list<string>> $headersOrSignature
     */
    private static function extractSignatureHeader(string|array $headersOrSignature): string
    {
        if (is_string($headersOrSignature)) {
            return trim($headersOrSignature);
        }
        foreach ($headersOrSignature as $k => $v) {
            if (strtolower((string) $k) === 'webhook-signature') {
                if (is_string($v)) {
                    return trim($v);
                }
                if (is_array($v) && isset($v[0]) && is_string($v[0])) {
                    return trim($v[0]);
                }
            }
        }
        return '';
    }

    /**
     * @return array{timestamp: int, signatures: list<string>}
     */
    public static function parseSignatureHeader(string $headerValue): array
    {
        $trimmed = trim($headerValue);
        if ($trimmed === '') {
            throw new WebhookException('Missing Webhook-Signature header.', WebhookException::SIGNATURE_MISSING);
        }

        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $trimmed) as $part) {
            $pos = strpos($part, '=');
            if ($pos === false || $pos === 0) {
                continue;
            }
            $k = trim(substr($part, 0, $pos));
            $v = trim(substr($part, $pos + 1));
            if ($k === 't' && ctype_digit($v)) {
                $timestamp = (int) $v;
            } elseif ($k === 'v1' && preg_match('/^[0-9a-fA-F]{64}$/', $v) === 1) {
                $signatures[] = strtolower($v);
            }
        }

        if ($timestamp === null || $signatures === []) {
            throw new WebhookException(
                'Malformed Webhook-Signature header. Expected `t={unix_timestamp},v1={sha256_hex}`.',
                WebhookException::SIGNATURE_INVALID_FORMAT
            );
        }

        return ['timestamp' => $timestamp, 'signatures' => $signatures];
    }

    public static function signPayload(string $rawBody, string $secret, ?int $timestamp = null): string
    {
        if ($secret === '') {
            throw new ConfigException('Webhook secret cannot be empty.');
        }
        $ts = $timestamp ?? time();
        $digest = hash_hmac('sha256', "{$ts}.{$rawBody}", $secret);
        return "t={$ts},v1={$digest}";
    }

    /**
     * @param string|array<string, string|list<string>> $headersOrSignature
     * @return array{timestamp: int, signatures: list<string>}
     */
    public static function verifySignature(
        string $rawBody,
        string|array $headersOrSignature,
        string $secret,
        int $toleranceSeconds = self::DEFAULT_TOLERANCE_SECONDS,
        ?int $nowTimestamp = null
    ): array {
        if ($secret === '') {
            throw new ConfigException('Webhook secret cannot be empty.');
        }
        if ($toleranceSeconds < 0) {
            throw new ConfigException('toleranceSeconds cannot be negative.');
        }

        $headerValue = self::extractSignatureHeader($headersOrSignature);
        $parsed = self::parseSignatureHeader($headerValue);

        if ($toleranceSeconds > 0) {
            $nowTs = $nowTimestamp ?? time();
            if (abs($nowTs - $parsed['timestamp']) > $toleranceSeconds) {
                throw new WebhookException(
                    "Webhook timestamp {$parsed['timestamp']} exceeds {$toleranceSeconds}s tolerance (now={$nowTs}).",
                    WebhookException::TIMESTAMP_EXPIRED
                );
            }
        }

        $expected = hash_hmac('sha256', $parsed['timestamp'] . '.' . $rawBody, $secret);
        foreach ($parsed['signatures'] as $candidate) {
            if (hash_equals($expected, $candidate)) {
                return $parsed;
            }
        }

        throw new WebhookException(
            'Webhook signature verification failed for all provided v1 signatures.',
            WebhookException::SIGNATURE_MISMATCH
        );
    }

    /**
     * @param string|array<string, string|list<string>> $headersOrSignature
     * @return array{type: string, data: array<string, mixed>}
     */
    public static function constructEvent(
        string $rawBody,
        string|array $headersOrSignature,
        string $secret,
        int $toleranceSeconds = self::DEFAULT_TOLERANCE_SECONDS,
        ?int $nowTimestamp = null
    ): array {
        self::verifySignature($rawBody, $headersOrSignature, $secret, $toleranceSeconds, $nowTimestamp);

        try {
            $decoded = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new WebhookException("Webhook body is not valid JSON: {$e->getMessage()}", WebhookException::INVALID_PAYLOAD);
        }

        if (
            !is_array($decoded)
            || !isset($decoded['type'])
            || !is_string($decoded['type'])
            || !isset(self::VALID_EVENT_TYPES[$decoded['type']])
            || !isset($decoded['data'])
            || !is_array($decoded['data'])
        ) {
            throw new WebhookException(
                'Webhook JSON payload does not match `{ type, data }` event contract.',
                WebhookException::INVALID_PAYLOAD
            );
        }

        return $decoded;
    }
}
