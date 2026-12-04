# JamsrPay Blesta Nonmerchant Gateway

Crypto payment gateway for Blesta (`components/gateways/nonmerchant/jamsrpay/`).

## Install
1. Download `jamsrpay-blesta.zip` and upload into `components/gateways/nonmerchant/jamsrpay/`.
2. Enable **JamsrPay Crypto** in Blesta Settings -> Payment Gateways -> Available.
3. Enter your `apisec_*` API Secret Key and `whsec_*` Webhook Signing Secret (both stored encrypted via `encryptableFields`).
4. Set your JamsrPay webhook URL to Blesta's standard nonmerchant callback URL (`https://your-blesta.example/callback/gw/{company_id}/jamsrpay/`).

## Test
```bash
php plugins/blesta/tests/BlestaPluginTest.php
```
