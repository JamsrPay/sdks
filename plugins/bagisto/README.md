# JamsrPay Bagisto (Laravel) Payment Gateway

Official Bagisto crypto payment gateway (`jamsrpay/bagisto-gateway`) powered by `jamsrpay/jamsrpay-php`.

## Install
```bash
composer require jamsrpay/bagisto-gateway
php artisan optimize:clear
```
Enable **JamsrPay Crypto Payments** under **Configure -> Sales -> Payment Methods**, configure `api_key` and `webhook_secret`, and point your JamsrPay webhook URL to `https://your-shop.example/jamsrpay/webhook` (and exclude `/jamsrpay/webhook` in CSRF middleware if needed).

## Test
```bash
php plugins/bagisto/tests/BagistoPluginTest.php
```
