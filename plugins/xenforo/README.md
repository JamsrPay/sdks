# JamsrPay XenForo 2 Payment Provider

Accept crypto payments for XenForo 2 User Upgrades & purchasables powered by `jamsrpay/jamsrpay-php`.

## Install
1. Download `jamsrpay-xenforo.zip` (`./scripts/build-plugins.sh`) and upload contents of `upload/` to your XenForo root (or install add-on ZIP in XenForo Admin).
2. Install **JamsrPay Crypto Payments** under **Add-ons**.
3. Create a Payment Profile under **Setup -> Payment profiles -> Add payment profile -> JamsrPay Crypto**.
4. Configure your JamsrPay webhook URL as `https://your-forum.example/payment_callback.php?_xfProvider=jamsrpay`.

## Test
```bash
php plugins/xenforo/tests/XenForoPluginTest.php
```
