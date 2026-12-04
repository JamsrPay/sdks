# JamsrPay Shopware 6 Plugin

Official Shopware 6 crypto payment plugin (`JamsrPay\Shopware6\JamsrPayShopware6`) powered by `jamsrpay/jamsrpay-php`.

## Install
```bash
composer require jamsrpay/shopware6-gateway
bin/console plugin:refresh
bin/console plugin:install --activate JamsrPayShopware6
```
Configure `apiKey` and `webhookSecret` in Shopware Admin and set webhook URL to `https://your-shop.example/store-api/jamsrpay/webhook`.

## Test
```bash
php plugins/shopware/tests/ShopwarePluginTest.php
```
