import json
from decimal import Decimal
from pathlib import Path
import unittest

from jamsrpay import (
    AssetId,
    AssetStatus,
    AssetType,
    FiatCurrencyId,
    InvoiceAdditionalStatus,
    InvoiceStatus,
    JamsrPayWebhookError,
    Money,
    NetworkId,
    PaymentIntentStatus,
    WebhookMoney,
    construct_webhook_event,
    normalize_api_error,
    sign_webhook_payload,
    verify_webhook_signature,
)

SDKS_ROOT = Path(__file__).resolve().parents[3]


def load_json(relative: str) -> dict:
    return json.loads((SDKS_ROOT / relative).read_text(encoding="utf-8"))


class TestConformanceFixtures(unittest.TestCase):
    def test_webhook_signature_fixtures(self) -> None:
        fixture = load_json("fixtures/webhook-signatures.json")
        self.assertGreaterEqual(len(fixture["cases"]), 8)

        for case in fixture["cases"]:
            with self.subTest(case=case["name"]):
                if case["expectedValid"]:
                    parsed = verify_webhook_signature(
                        case["rawBody"],
                        case["signatureHeader"],
                        case["secret"],
                        tolerance_seconds=case["toleranceSeconds"],
                        now_timestamp=case["nowTimestamp"],
                    )
                    self.assertGreater(len(parsed.signatures), 0)

                    event = construct_webhook_event(
                        case["rawBody"].encode("utf-8"),
                        {"Webhook-Signature": case["signatureHeader"]},
                        case["secret"],
                        tolerance_seconds=case["toleranceSeconds"],
                        now_timestamp=case["nowTimestamp"],
                    )
                    self.assertEqual(event.type, case["expectedEventType"])
                else:
                    with self.assertRaises(JamsrPayWebhookError) as ctx:
                        construct_webhook_event(
                            case["rawBody"],
                            case["signatureHeader"],
                            case["secret"],
                            tolerance_seconds=case["toleranceSeconds"],
                            now_timestamp=case["nowTimestamp"],
                        )
                    self.assertEqual(ctx.exception.code, case["expectedErrorCode"])

    def test_sign_webhook_payload_roundtrip(self) -> None:
        body = '{"type":"invoice.expired","data":{"invoice_id":"inv_1","store_id":"str_1"}}'
        secret = "whsec_test_roundtrip_secret"
        ts = 1764768000
        sig = sign_webhook_payload(raw_body=body, secret=secret, timestamp=ts)
        event = construct_webhook_event(
            body,
            sig,
            secret,
            now_timestamp=ts + 10,
            tolerance_seconds=300,
        )
        self.assertEqual(event.type, "invoice.expired")
        self.assertEqual(event.data.invoice_id, "inv_1")

    def test_problem_details_fixtures(self) -> None:
        fixture = load_json("fixtures/problem-details.json")
        self.assertGreaterEqual(len(fixture["cases"]), 6)

        for case in fixture["cases"]:
            with self.subTest(case=case["name"]):
                err = normalize_api_error(
                    http_status=case["httpStatus"],
                    headers=case["headers"],
                    body=case["body"],
                )
                expected = case["expected"]
                self.assertEqual(err.status, expected["status"])
                self.assertEqual(err.code, expected["code"])
                self.assertEqual(err.message, expected["message"])
                self.assertEqual(err.title, expected["title"])
                self.assertEqual(err.type, expected["type"])
                self.assertEqual(err.field, expected.get("field"))
                self.assertEqual(err.request_id, expected["requestId"])
                self.assertEqual(err.retryable, expected["retryable"])
                self.assertEqual(
                    err.retry_after_seconds, expected["retryAfterSeconds"]
                )

    def test_money_serialization_fixtures(self) -> None:
        fixture = load_json("fixtures/money-serialization.json")
        for case in fixture["cases"]:
            with self.subTest(case=case["name"]):
                raw = case["json"]
                expected = case["expected"]
                if case["kind"] == "rest_money":
                    money = Money.from_dict(raw)
                    self.assertEqual(money.atomic, expected["atomic"])
                    self.assertEqual(money.formatted, expected["formatted"])
                    self.assertEqual(money.display, expected["display"])
                    self.assertEqual(money.as_decimal(), Decimal(expected["formatted"]))
                else:
                    wmoney = WebhookMoney.from_dict(raw)
                    self.assertEqual(wmoney.atomic, expected["atomic"])
                    self.assertEqual(wmoney.formatted, expected.get("formatted"))
                    if wmoney.formatted is not None:
                        self.assertEqual(
                            wmoney.as_decimal(), Decimal(expected["formatted"])
                        )
                    else:
                        self.assertEqual(
                            wmoney.as_decimal(),
                            Decimal(expected["atomic"]).scaleb(-expected["decimals"]),
                        )

    def test_enums_match_public_openapi_spec(self) -> None:
        spec = load_json("specs/public.openapi.json")
        schemas = spec["components"]["schemas"]

        self.assertEqual({e.value for e in AssetId}, set(schemas["AssetId"]["enum"]))
        self.assertEqual({e.value for e in AssetId}, set(schemas["AssetIdDto"]["enum"]))
        self.assertEqual(
            {e.value for e in FiatCurrencyId}, set(schemas["FiatCurrencyId"]["enum"])
        )
        self.assertEqual({e.value for e in NetworkId}, set(schemas["NetworkId"]["enum"]))
        self.assertEqual(
            {e.value for e in InvoiceStatus}, set(schemas["InvoiceStatus"]["enum"])
        )
        self.assertEqual(
            {e.value for e in InvoiceAdditionalStatus},
            set(schemas["InvoiceAdditionalStatus"]["enum"]),
        )
        self.assertEqual(
            {e.value for e in PaymentIntentStatus},
            set(schemas["PaymentIntentStatus"]["enum"]),
        )
        self.assertEqual(
            {e.value for e in AssetType}, set(schemas["AssetTypeDto"]["enum"])
        )
        self.assertEqual(
            {e.value for e in AssetStatus}, set(schemas["AssetStatusDto"]["enum"])
        )


if __name__ == "__main__":
    unittest.main()
