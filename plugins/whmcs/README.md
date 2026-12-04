# JamsrPay WHMCS Gateway Module

Official WHMCS third-party crypto payment gateway powered by `jamsrpay/jamsrpay-php`.

## Installation
1. Download `jamsrpay-whmcs.zip` and extract into your WHMCS web root (`modules/gateways/`).
2. In WHMCS Admin, open **System Settings -> Apps & Integrations** or **Payment Gateways -> All Payment Gateways** and activate **JamsrPay Crypto Payments**.
3. Configure **API Secret Key** (`apisec_live_*` or `apisec_test_*`) and **Webhook Signing Secret** (`whsec_live_*` or `whsec_test_*`).
4. In your JamsrPay Dashboard, set your webhook URL to:
   `https://billing.your-domain.com/modules/gateways/callback/jamsrpay.php`

## Test
```bash
php plugins/whmcs/tests/WhmcsPluginTest.php
```
