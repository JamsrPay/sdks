# JamsrPay Magento 2 / Adobe Commerce Module

Official Magento 2 payment module (`JamsrPay_Gateway`) powered by `jamsrpay/jamsrpay-php`.

## Install (Composer)
```bash
composer require jamsrpay/magento2-gateway
bin/magento module:enable JamsrPay_Gateway
bin/magento setup:upgrade
bin/magento setup:di:compile
```

Configure in **Admin -> Stores -> Configuration -> Sales -> Payment Methods -> JamsrPay Crypto Payments** and point your JamsrPay webhook URL to `https://your-store.example/jamsrpay/webhook/index`.

## Test
```bash
php plugins/magento/tests/MagentoPluginTest.php
```
