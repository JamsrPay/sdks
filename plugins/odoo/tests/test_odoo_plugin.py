import json
import sys
import types
import unittest
from pathlib import Path
from unittest.mock import patch

ROOT = Path(__file__).resolve().parents[3]
sys.path.insert(0, str(ROOT / "packages/python/src"))
sys.path.insert(0, str(ROOT / "plugins/odoo"))

# Minimal Odoo & Werkzeug module stubs so real jamsrpay Python SDK runs cleanly in CI.
werkzeug_mod = types.ModuleType("werkzeug")
werkzeug_exc = types.ModuleType("werkzeug.exceptions")
werkzeug_urls = types.ModuleType("werkzeug.urls")
werkzeug_exc.BadRequest = type("BadRequest", (Exception,), {})
werkzeug_exc.Forbidden = type("Forbidden", (Exception,), {})
werkzeug_urls.url_join = lambda base, rel: base.rstrip("/") + "/" + rel.lstrip("/")
werkzeug_mod.exceptions = werkzeug_exc
werkzeug_mod.urls = werkzeug_urls
sys.modules.setdefault("werkzeug", werkzeug_mod)
sys.modules.setdefault("werkzeug.exceptions", werkzeug_exc)
sys.modules.setdefault("werkzeug.urls", werkzeug_urls)

odoo_mod = types.ModuleType("odoo")
odoo_http = types.ModuleType("odoo.http")
odoo_exc = types.ModuleType("odoo.exceptions")
odoo_fields = types.ModuleType("odoo.fields")
odoo_models = types.ModuleType("odoo.models")
odoo_addons = types.ModuleType("odoo.addons")
odoo_addons_pay = types.ModuleType("odoo.addons.payment")

class ValidationError(Exception):
    pass

class StubModel:
    def _get_supported_currencies(self):
        return []
    def _get_specific_rendering_values(self, pv):
        return {}
    def _get_tx_from_notification_data(self, pc, nd):
        return []
    def _process_notification_data(self, nd):
        pass

odoo_mod._ = lambda s, *args: s % args if args else s
odoo_exc.ValidationError = ValidationError
odoo_fields.Selection = lambda *a, **kw: None
odoo_fields.Char = lambda *a, **kw: None
odoo_models.Model = StubModel
odoo_http.Controller = object
odoo_http.route = lambda *a, **kw: (lambda fn: fn)
odoo_http.request = None
odoo_addons_pay.setup_provider = lambda *a: None
odoo_addons_pay.reset_payment_provider = lambda *a: None
sys.modules.setdefault("odoo", odoo_mod)
sys.modules.setdefault("odoo.http", odoo_http)
sys.modules.setdefault("odoo.exceptions", odoo_exc)
sys.modules.setdefault("odoo.fields", odoo_fields)
sys.modules.setdefault("odoo.models", odoo_models)
sys.modules.setdefault("odoo.addons", odoo_addons)
sys.modules.setdefault("odoo.addons.payment", odoo_addons_pay)

from jamsrpay import JamsrPay, JamsrPayWebhookError, sign_webhook_payload  # noqa: E402
from payment_jamsrpay.controllers.main import process_jamsrpay_webhook_payload  # noqa: E402
from payment_jamsrpay.models.payment_transaction import PaymentTransaction  # noqa: E402


class FakeHttpResponse:
    def __init__(self, status, body, headers=None):
        self.status = status
        self._body = json.dumps(body).encode("utf-8")
        self.headers = headers or {"Content-Type": "application/json"}

    def read(self):
        return self._body

    def __enter__(self):
        return self

    def __exit__(self, *args):
        return False


class OdooPluginTest(unittest.TestCase):
    def test_checkout_intent_and_webhook_reconciliation(self):
        def fake_urlopen(req, timeout=None):
            url = req.full_url if hasattr(req, "full_url") else str(req)
            if url.endswith("/v1/payment-intents"):
                return FakeHttpResponse(201, {
                    "id": "pay_odoo_1",
                    "store_id": "store_odoo",
                    "pricing_currency": "USD",
                    "status": "AWAITING_PAYMENT",
                    "checkout_url": "https://pay-sandbox.jamsrpay.cloud/p/pay_odoo_1",
                })
            if url.endswith("/v1/invoices/inv_odoo_1"):
                return FakeHttpResponse(200, {
                    "id": "inv_odoo_1",
                    "store_id": "store_odoo",
                    "status": "PAID",
                    "asset_id": "USDT",
                    "network_id": "TRON_MAINNET",
                    "checkout_url": "https://pay-sandbox.jamsrpay.cloud/p/pay_odoo_1",
                    "amounts": {
                        "pricing": {"currency": "USD", "decimals": 2, "atomic": "4200", "formatted": "42", "display": "42 USD"}
                    },
                    "payment_intent": {"id": "pay_odoo_1", "external_id": "SO042"},
                    "transactions": [],
                })
            return FakeHttpResponse(404, {})

        sdk = JamsrPay(api_key="apisec_test_odoo")
        provider = types.SimpleNamespace(
            jamsrpay_api_key="apisec_test_odoo",
            jamsrpay_webhook_secret="whsec_test_odoo",
            get_base_url=lambda: "https://odoo.example",
            _jamsrpay_make_client=lambda: sdk,
        )

        tx = PaymentTransaction()
        tx.provider_code = "jamsrpay"
        tx.provider_id = provider
        tx.amount = 42.0
        tx.currency_id = types.SimpleNamespace(name="USD")
        tx.reference = "SO042"
        tx.state = "draft"
        tx.provider_reference = ""
        tx._done = False
        tx._set_done = lambda: setattr(tx, "_done", True)
        tx._set_pending = lambda: setattr(tx, "state", "pending")
        tx._set_canceled = lambda: setattr(tx, "state", "cancel")

        with patch("urllib.request.urlopen", side_effect=fake_urlopen):
            render_vals = tx._get_specific_rendering_values({})
            self.assertEqual(render_vals["api_url"], "https://pay-sandbox.jamsrpay.cloud/p/pay_odoo_1")
            self.assertEqual(tx.provider_reference, "pay_odoo_1")

            now = 1764768000
            raw = json.dumps({
                "type": "invoice.paid",
                "data": {
                    "invoice_id": "inv_odoo_1",
                    "store_id": "store_odoo",
                    "paid_amount": {"atomic": "42000000", "decimals": 6, "formatted": "42.000000"},
                    "status": "PAID",
                },
            }).encode("utf-8")
            sig = sign_webhook_payload(raw_body=raw, secret="whsec_test_odoo", timestamp=now)
            notif = process_jamsrpay_webhook_payload(provider, raw, {"Webhook-Signature": sig}, now_timestamp=now)
            self.assertEqual(notif["external_id"], "SO042")
            tx._process_notification_data(notif)
            self.assertTrue(tx._done)
            self.assertEqual(tx.provider_reference, "inv_odoo_1")

            with self.assertRaises(JamsrPayWebhookError):
                process_jamsrpay_webhook_payload(provider, raw, {"Webhook-Signature": f"t={now},v1=" + "0" * 64}, now_timestamp=now)


if __name__ == "__main__":
    unittest.main()
