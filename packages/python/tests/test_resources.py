import json
import unittest

from jamsrpay import (
    AssetId,
    AsyncJamsrPay,
    FiatCurrencyId,
    HttpRequest,
    HttpResponse,
    JamsrPay,
    JamsrPayConfigError,
    NetworkId,
    StreamResponse,
)


class RecordingTransport:
    def __init__(self, handler):
        self._handler = handler
        self.requests: list[HttpRequest] = []

    def send(self, request: HttpRequest) -> HttpResponse:
        self.requests.append(request)
        return self._handler(request)

    def stream(self, request: HttpRequest) -> StreamResponse:
        raise NotImplementedError


class TestResources(unittest.IsolatedAsyncioTestCase):
    def test_sync_resources(self) -> None:
        sample_invoice = {
            "id": "inv_1",
            "store_id": "str_1",
            "status": "AWAITING_PAYMENT",
            "asset_id": "USDT",
            "network_id": "TRON_MAINNET",
            "transactions": [],
            "checkout_url": "https://pay-sandbox.jamsrpay.cloud/p/pi_1",
        }
        sample_intent = {
            "id": "pi_1",
            "store_id": "str_1",
            "pricing_currency": "USD",
            "status": "AWAITING_PAYMENT",
            "checkout_url": "https://pay-sandbox.jamsrpay.cloud/p/pi_1",
        }

        def handler(req: HttpRequest) -> HttpResponse:
            if req.url.endswith("/v1/assets"):
                body = {
                    "assets": [
                        {
                            "id": "USDT",
                            "symbol": "USDT",
                            "name": "Tether",
                            "type": "TOKEN",
                            "status": "ACTIVE",
                            "logo": "https://cdn.jamsrpay.cloud/assets/usdt.svg",
                        }
                    ]
                }
            elif req.url.endswith("/v1/assets/USDT"):
                body = {
                    "id": "USDT",
                    "symbol": "USDT",
                    "name": "Tether",
                    "type": "TOKEN",
                    "status": "ACTIVE",
                    "logo": "https://cdn.jamsrpay.cloud/assets/usdt.svg",
                }
            elif req.url.endswith("/v1/store-assets/store_123"):
                body = {
                    "store_assets": [
                        {"asset_id": "USDT", "network_id": "TRON_MAINNET"}
                    ]
                }
            elif req.url.endswith("/v1/payment-intents") or req.url.endswith(
                "/v1/payment-intents/pi_1"
            ):
                body = sample_intent
            else:
                body = sample_invoice
            return HttpResponse(
                status=200,
                headers={"Content-Type": "application/json"},
                body=json.dumps(body).encode("utf-8"),
            )

        transport = RecordingTransport(handler)
        client = JamsrPay(api_key="apisec_test_123", transport=transport)

        inv = client.invoices.create(
            pricing_amount="100.50",
            pricing_currency=FiatCurrencyId.USD,
            asset_id=AssetId.USDT,
            network_id=NetworkId.TRON_MAINNET,
            external_id="order_1",
        )
        self.assertEqual(inv.id, "inv_1")
        self.assertEqual(client.invoices.get("inv_1").asset_id, "USDT")

        intent = client.payment_intents.create(
            pricing_amount="49.99", pricing_currency=FiatCurrencyId.USD
        )
        self.assertEqual(intent.id, "pi_1")
        self.assertEqual(client.payment_intents.get("pi_1").id, "pi_1")
        self.assertEqual(
            client.invoices.create_for_payment(
                "pi_1", asset_id=AssetId.USDT, network_id=NetworkId.TRON_MAINNET
            ).id,
            "inv_1",
        )

        self.assertEqual(len(client.assets.list()), 1)
        self.assertEqual(client.assets.get(AssetId.USDT).name, "Tether")
        self.assertEqual(client.store_assets.list("store_123")[0].asset_id, "USDT")

        with self.assertRaises(JamsrPayConfigError):
            client.store_assets.list("   ")

    async def test_async_client(self) -> None:
        transport = RecordingTransport(
            lambda _r: HttpResponse(
                status=200,
                headers={},
                body=json.dumps(
                    {
                        "store_assets": [
                            {"asset_id": "TRX", "network_id": "TRON_MAINNET"}
                        ]
                    }
                ).encode("utf-8"),
            )
        )
        async with AsyncJamsrPay(environment="sandbox", transport=transport) as client:
            pairs = await client.store_assets.list("store_123")
            self.assertEqual(pairs[0].asset_id, "TRX")


if __name__ == "__main__":
    unittest.main()
