<?php

declare(strict_types=1);

namespace JamsrPay\Resource;

use JamsrPay\Http\HttpClient;

final class PaymentIntentsResource
{
    public function __construct(private readonly HttpClient $http)
    {
    }

    /**
     * @param array<string, mixed> $params
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function create(array $params, array $options = []): array
    {
        return $this->http->requestJson('POST', '/v1/payment-intents', $params, true, true, $options);
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function get(string $paymentIntentId, array $options = []): array
    {
        $id = HttpClient::requirePathParam($paymentIntentId, 'paymentIntentId');
        return $this->http->requestJson('GET', "/v1/payment-intents/{$id}", null, false, false, $options);
    }

    /**
     * @param array<string, mixed> $params
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function createInvoice(string $paymentIntentId, array $params, array $options = []): array
    {
        $id = HttpClient::requirePathParam($paymentIntentId, 'paymentIntentId');
        return $this->http->requestJson('POST', "/v1/payment-intents/{$id}/invoices", $params, false, true, $options);
    }
}
