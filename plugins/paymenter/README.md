# JamsrPay Paymenter v1 Gateway Extension

Crypto payment gateway extension for Paymenter (VPS/game-server/hosting panel billing).

## Installation
1. Install via Composer (`composer require jamsrpay/paymenter-gateway`) or extract `jamsrpay-paymenter.zip` into `extensions/Gateways/JamsrPay/`.
2. Enable **JamsrPay** under Paymenter Admin -> Extensions -> Gateways.
3. Configure `api_key` and `webhook_secret` and point your JamsrPay webhook URL to `/extensions/jamsrpay/webhook`.

## Test
```bash
php plugins/paymenter/tests/PaymenterPluginTest.php
```
