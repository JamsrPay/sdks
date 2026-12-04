# JamsrPay NamelessMC Store Gateway

Crypto payment gateway for NamelessMC Store (Minecraft & gaming communities) powered by `jamsrpay/jamsrpay-php`.

## Installation
1. Download `jamsrpay-namelessmc.zip` and extract `JamsrPay/` into `modules/Store/gateways/JamsrPay/`.
2. Enable **JamsrPay** under StaffCP -> Store -> Gateways and set `api_key` + `webhook_secret`.
3. Configure NamelessMC Store gateway listener URL in your JamsrPay Dashboard.

## Test
```bash
php plugins/namelessmc/tests/NamelessMcPluginTest.php
```
