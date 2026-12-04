# JamsrPay E-Commerce, Billing & ERP Plugins

Official ready-to-install JamsrPay cryptocurrency payment plugins built on top of [`jamsrpay/jamsrpay-php`](../packages/php), [`@jamsrpay/sdk`](../packages/typescript), and [`jamsrpay`](../packages/python).

Every plugin enforces the same security & settlement invariants:
- **Hosted checkout redirects** via `POST /v1/payment-intents` (`external_id`, deterministic `Idempotency-Key`, auto Sandbox/Production prefix routing).
- **Constant-time raw-body HMAC verification** (`Webhook-Signature`) using exact unparsed HTTP body bytes.
- **Authoritative order reconciliation** via `GET /v1/invoices/{invoice_id}`, verifying `store_id`, `payment_intent.id`, `external_id`, pricing currency, and pricing amount before marking local orders/invoices paid.
- **Idempotent state transitions** (`invoice.payment_detected` / `confirmation_started` -> confirming/on-hold, `invoice.paid` (`PAID`) -> paid/completed once, `invoice.expired` -> cancel only if unpaid).

## Supported Plugins

| Platform | Directory | Underlying SDK | Distribution |
| --- | --- | --- | --- |
| **WooCommerce** (Classic + Blocks + HPOS) | [`woocommerce/`](woocommerce/README.md) | `jamsrpay/jamsrpay-php` | `jamsrpay-woocommerce.zip` |
| **Easy Digital Downloads (EDD)** | [`edd/`](edd/README.md) | `jamsrpay/jamsrpay-php` | `jamsrpay-edd.zip` |
| **WHMCS** | [`whmcs/`](whmcs/README.md) | `jamsrpay/jamsrpay-php` | `jamsrpay-whmcs.zip` |
| **Paymenter v1** | [`paymenter/`](paymenter/README.md) | `jamsrpay/jamsrpay-php` | Composer / `jamsrpay-paymenter.zip` |
| **FOSSBilling** | [`fossbilling/`](fossbilling/README.md) | `jamsrpay/jamsrpay-php` | `jamsrpay-fossbilling.zip` |
| **Blesta** | [`blesta/`](blesta/README.md) | `jamsrpay/jamsrpay-php` | `jamsrpay-blesta.zip` |
| **NamelessMC Store** | [`namelessmc/`](namelessmc/README.md) | `jamsrpay/jamsrpay-php` | `jamsrpay-namelessmc.zip` |
| **PrestaShop 8 / 9** | [`prestashop/`](prestashop/README.md) | `jamsrpay/jamsrpay-php` | `jamsrpay-prestashop.zip` |
| **OpenCart 4** | [`opencart/`](opencart/README.md) | `jamsrpay/jamsrpay-php` | `jamsrpay-opencart.ocmod.zip` |
| **Magento 2 / Adobe Commerce** | [`magento/`](magento/README.md) | `jamsrpay/jamsrpay-php` | Composer (`jamsrpay/magento2-gateway`) |
| **Shopware 6** | [`shopware/`](shopware/README.md) | `jamsrpay/jamsrpay-php` | Composer (`jamsrpay/shopware6-gateway`) |
| **XenForo 2** | [`xenforo/`](xenforo/README.md) | `jamsrpay/jamsrpay-php` | `jamsrpay-xenforo.zip` |
| **Bagisto (Laravel)** | [`bagisto/`](bagisto/README.md) | `jamsrpay/jamsrpay-php` | Composer (`jamsrpay/bagisto-gateway`) |
| **Medusa v2** | [`medusa/`](medusa/README.md) | `@jamsrpay/sdk` | npm (`@jamsrpay/medusa-payment`) |
| **Shopify Payments (Offsite App)** | [`shopify/`](shopify/README.md) | `@jamsrpay/sdk` | Node Service + Shopify Extension |
| **Odoo 17 / 18** | [`odoo/`](odoo/README.md) | `jamsrpay` (Python) | `jamsrpay-odoo.zip` |

## Testing & Building Standalone ZIPs

```bash
./scripts/test-plugins.sh
./scripts/build-plugins.sh
```
