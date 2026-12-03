# jamsrpay-php

Official zero-dependency PHP 8.1+ SDK for the **JamsrPay** cryptocurrency payment gateway.

## Installation

```bash
composer require jamsrpay/jamsrpay-php
```

Or require [`src/autoload.php`](src/autoload.php) directly if integrating without Composer.

## Quick Start

```php
<?php
use JamsrPay\Enum\AssetId;
use JamsrPay\Enum\FiatCurrencyId;
use JamsrPay\Enum\NetworkId;
use JamsrPay\JamsrPayClient;

$client = new JamsrPayClient(getenv('JAMSRPAY_API_KEY'));

$intent = $client->paymentIntents->create([
    'pricing_amount' => '49.99',
    'pricing_currency' => FiatCurrencyId::USD,
    'payment_title' => 'Order #1042',
]);

$invoice = $client->paymentIntents->createInvoice($intent['id'], [
    'asset_id' => AssetId::USDT,
    'network_id' => NetworkId::TRON_MAINNET,
]);
```

## Webhook Verification

```php
use JamsrPay\Webhooks\Webhook;

$rawBody = file_get_contents('php://input');
$event = Webhook::constructEvent($rawBody, $_SERVER['HTTP_WEBHOOK_SIGNATURE'] ?? '', getenv('JAMSRPAY_WEBHOOK_SECRET'));
```

## Running Tests

```bash
php tests/run.php
```
