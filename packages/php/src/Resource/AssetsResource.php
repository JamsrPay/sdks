<?php

declare(strict_types=1);

namespace JamsrPay\Resource;

use JamsrPay\Enum\AssetId;
use JamsrPay\Http\HttpClient;

final class AssetsResource
{
    public function __construct(private readonly HttpClient $http)
    {
    }

    /**
     * @param array<string, mixed> $options
     * @return list<array<string, mixed>>
     */
    public function list(array $options = []): array
    {
        $resp = $this->http->requestJson('GET', '/v1/assets', null, false, false, $options);
        /** @var list<array<string, mixed>> */
        return is_array($resp['assets'] ?? null) ? $resp['assets'] : [];
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function get(AssetId|string $assetId, array $options = []): array
    {
        $raw = $assetId instanceof AssetId ? $assetId->value : $assetId;
        $id = HttpClient::requirePathParam($raw, 'assetId');
        return $this->http->requestJson('GET', "/v1/assets/{$id}", null, false, false, $options);
    }
}
