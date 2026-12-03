<?php

declare(strict_types=1);

namespace JamsrPay;

use JamsrPay\Http\HttpClient;
use JamsrPay\Http\TransportInterface;
use JamsrPay\Resource\AssetsResource;
use JamsrPay\Resource\InvoicesResource;
use JamsrPay\Resource\PaymentIntentsResource;
use JamsrPay\Resource\StoreAssetsResource;

final class JamsrPayClient
{
    public readonly string $environment;
    public readonly string $baseUrl;
    public readonly InvoicesResource $invoices;
    public readonly PaymentIntentsResource $paymentIntents;
    public readonly AssetsResource $assets;
    public readonly StoreAssetsResource $storeAssets;

    /**
     * @param array<string, mixed> $options
     * @param callable(int): void|null $sleepMsFn
     */
    public function __construct(
        ?string $apiKey = null,
        array $options = [],
        ?TransportInterface $transport = null,
        ?callable $sleepMsFn = null
    ) {
        $resolved = Config::resolve($apiKey, $options);
        $this->environment = $resolved->environment;
        $this->baseUrl = $resolved->baseUrl;

        $http = new HttpClient($resolved, $transport, $sleepMsFn);
        $this->invoices = new InvoicesResource($http);
        $this->paymentIntents = new PaymentIntentsResource($http);
        $this->assets = new AssetsResource($http);
        $this->storeAssets = new StoreAssetsResource($http);
    }
}
