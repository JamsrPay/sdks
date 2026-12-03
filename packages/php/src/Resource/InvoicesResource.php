<?php

declare(strict_types=1);

namespace JamsrPay\Resource;

use JamsrPay\Http\HttpClient;

final class InvoicesResource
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
        return $this->http->requestJson('POST', '/v1/invoices', $params, true, true, $options);
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function get(string $invoiceId, array $options = []): array
    {
        $id = HttpClient::requirePathParam($invoiceId, 'invoiceId');
        return $this->http->requestJson('GET', "/v1/invoices/{$id}", null, false, false, $options);
    }

    /**
     * @param array<string, mixed> $options
     * @return list<array<string, mixed>>
     */
    public function streamEvents(string $invoiceId, array $options = []): array
    {
        $id = HttpClient::requirePathParam($invoiceId, 'invoiceId');
        return $this->http->streamSseEvents("/v1/invoices/{$id}/events", $options);
    }

    /**
     * @param callable(array<string, mixed>): (bool|void) $onEvent
     * @param array<string, mixed> $options
     */
    public function listenEvents(string $invoiceId, callable $onEvent, array $options = []): void
    {
        $id = HttpClient::requirePathParam($invoiceId, 'invoiceId');
        $this->http->listenSseEvents("/v1/invoices/{$id}/events", $onEvent, $options);
    }
}
