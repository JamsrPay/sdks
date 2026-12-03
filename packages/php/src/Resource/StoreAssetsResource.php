<?php

declare(strict_types=1);

namespace JamsrPay\Resource;

use JamsrPay\Http\HttpClient;

final class StoreAssetsResource
{
    public function __construct(private readonly HttpClient $http)
    {
    }

    /**
     * @param array<string, mixed> $options
     * @return list<array<string, mixed>>
     */
    public function list(string $storeId, array $options = []): array
    {
        $id = HttpClient::requirePathParam($storeId, 'storeId');
        $resp = $this->http->requestJson('GET', "/v1/store-assets/{$id}", null, false, false, $options);
        /** @var list<array<string, mixed>> */
        return is_array($resp['store_assets'] ?? null) ? $resp['store_assets'] : [];
    }
}
