# JamsrPay FOSSBilling Payment Adapter

Official FOSSBilling crypto payment gateway powered by `jamsrpay/jamsrpay-php`.

## Installation
1. Download `jamsrpay-fossbilling.zip` and extract into `<fossbilling_root>/library/Payment/Adapter/JamsrPay/`.
2. Enable **JamsrPay** in FOSSBilling Admin -> System -> Payment Gateways.
3. Configure `api_key` and `webhook_secret`.

## Test
```bash
php plugins/fossbilling/tests/FossbillingPluginTest.php
```
