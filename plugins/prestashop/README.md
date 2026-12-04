# JamsrPay PrestaShop 8/9 Module

Official PrestaShop crypto payment module powered by `jamsrpay/jamsrpay-php`.

## Install
1. Download `jamsrpay-prestashop.zip` and upload in PrestaShop **Modules -> Module Manager -> Upload a module**.
2. Open module configuration and set `API Secret Key` + `Webhook Signing Secret`.
3. Set your JamsrPay webhook endpoint to the URL displayed in module settings (`https://your-shop.example/module/jamsrpay/webhook`).

## Test
```bash
php plugins/prestashop/tests/PrestaShopPluginTest.php
```
