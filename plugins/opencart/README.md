# JamsrPay OpenCart 4 Extension

Crypto payment extension for OpenCart 4 (`extension/jamsrpay/`).

## Install
1. Download `jamsrpay-opencart.ocmod.zip` (`./scripts/build-plugins.sh`).
2. In OpenCart Admin -> **Extensions -> Installer**, upload the archive, then install **JamsrPay Crypto Payments** under **Extensions -> Payments**.
3. Enter your `apisec_*` key and `whsec_*` secret; copy the webhook URL into your JamsrPay dashboard.

## Test
```bash
php plugins/opencart/tests/OpenCartPluginTest.php
```
