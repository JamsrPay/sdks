# JamsrPay Odoo Payment Provider (`payment_jamsrpay`)

Official Odoo 17 / 18 payment provider addon powered by the `jamsrpay` Python SDK (`pip install jamsrpay`).

## Installation
1. Install the Python SDK in your Odoo environment:
   ```bash
   pip install jamsrpay>=0.1.0
   ```
2. Copy `payment_jamsrpay/` into your Odoo `addons_path` (or extract `jamsrpay-odoo.zip`).
3. Activate Developer Mode -> **Apps -> Update Apps List**, then install **Payment Provider: JamsrPay**.
4. Configure **API Secret Key** and **Webhook Signing Secret** under **Invoicing / Website -> Configuration -> Payment Providers -> JamsrPay Crypto**.
5. Point your JamsrPay webhook URL to `https://your-odoo.example/payment/jamsrpay/webhook`.

## Test
```bash
PYTHONPATH=packages/python/src:plugins/odoo python3 -m unittest discover -s plugins/odoo/tests -v
```
