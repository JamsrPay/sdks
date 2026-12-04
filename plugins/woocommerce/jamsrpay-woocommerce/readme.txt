=== JamsrPay Crypto Payments for WooCommerce ===
Contributors: jamsrpay
Tags: crypto, usdt, bitcoin, payment gateway, woocommerce
Requires at least: 6.2
Tested up to: 6.7
Requires PHP: 8.1
Stable tag: 0.1.0
License: MIT
License URI: https://opensource.org/licenses/MIT

Accept USDT, USDC, BTC, ETH, SOL, TRX, BNB, LTC, and POL crypto payments in WooCommerce via JamsrPay.

== Description ==

Official JamsrPay cryptocurrency payment gateway for WooCommerce. Supports Classic Checkout, WooCommerce Checkout Blocks, HPOS (`custom_order_tables`), automatic Sandbox/Production routing by API key prefix, and HMAC-SHA256 webhook signature verification.

== Installation ==

1. Download `jamsrpay-woocommerce.zip` from GitHub Releases or upload the `jamsrpay-woocommerce` directory into `wp-content/plugins/`.
2. Activate **JamsrPay Crypto Payments for WooCommerce** in WordPress Plugins.
3. Go to **WooCommerce -> Settings -> Payments -> JamsrPay Crypto Payments**.
4. Enter your JamsrPay **API Secret Key** (`apisec_live_*` or `apisec_test_*`) and **Webhook Signing Secret** (`whsec_live_*` or `whsec_test_*`).
5. Copy the displayed Webhook URL (`https://your-store.example/?wc-api=wc_gateway_jamsrpay`) into your JamsrPay dashboard webhook settings.
