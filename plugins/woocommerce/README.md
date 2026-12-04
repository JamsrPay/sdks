# JamsrPay WooCommerce Plugin

Official WordPress / WooCommerce crypto payment gateway powered by `jamsrpay/jamsrpay-php`.

## Features
- Classic WooCommerce Checkout + **WooCommerce Checkout Blocks** (`AbstractPaymentMethodType`)
- **HPOS** (`custom_order_tables`) compatibility
- Automatic Sandbox (`apisec_test_*`) / Production (`apisec_live_*`) detection
- Idempotent Payment Intent creation and hosted checkout redirect (`checkout_url`)
- Raw-body HMAC-SHA256 `Webhook-Signature` verification + authoritative `GET /v1/invoices/{id}` reconciliation
- Order total, currency, PaymentIntent, and external ID verification before settlement
- Idempotent `invoice.payment_detected`, `invoice.confirmation_started`, `invoice.paid`, and `invoice.expired` handling

## Webhook Endpoint
Configure this URL in your JamsrPay dashboard:
`https://your-store.com/?wc-api=wc_gateway_jamsrpay`

## Build Standalone ZIP & Test
```bash
./scripts/build-plugins.sh
php plugins/woocommerce/tests/WooCommercePluginTest.php
```
