import unittest

from jamsrpay import (
    JamsrPay,
    JamsrPayWebhookError,
    construct_webhook_event,
    sign_webhook_payload,
    verify_webhook_signature,
)


class TestWebhooks(unittest.TestCase):
    def test_case_insensitive_headers_and_zero_tolerance(self) -> None:
        secret = "whsec_live_py_secret"
        body = b'{"type":"invoice.confirmation_started","data":{"invoice_id":"inv_9","store_id":"str_9"}}'
        old_ts = 1700000000
        sig = sign_webhook_payload(raw_body=body, secret=secret, timestamp=old_ts)

        client = JamsrPay(api_key="apisec_live_py")
        ev = client.webhooks.construct_event(
            body,
            {"WEBHOOK-SIGNATURE": [sig]},
            secret,
            tolerance_seconds=0,
            now_timestamp=old_ts + 9999999,
        )
        self.assertEqual(ev.type, "invoice.confirmation_started")
        self.assertEqual(ev.data.invoice_id, "inv_9")

        parsed = verify_webhook_signature(
            body, sig, secret, tolerance_seconds=0
        )
        self.assertEqual(parsed.timestamp, old_ts)

    def test_rejects_invalid_event_payload_even_when_signed(self) -> None:
        secret = "whsec_live_py_secret"
        bad_body = '{"hello":"world"}'
        ts = 1764768000
        sig = sign_webhook_payload(raw_body=bad_body, secret=secret, timestamp=ts)
        with self.assertRaises(JamsrPayWebhookError) as ctx:
            construct_webhook_event(bad_body, sig, secret, now_timestamp=ts)
        self.assertEqual(ctx.exception.code, "WEBHOOK_INVALID_PAYLOAD")


if __name__ == "__main__":
    unittest.main()
