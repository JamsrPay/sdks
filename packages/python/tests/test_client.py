import json
import unittest

from jamsrpay import (
    AssetId,
    ENVIRONMENT_BASE_URLS,
    FiatCurrencyId,
    HttpRequest,
    HttpResponse,
    JamsrPay,
    JamsrPayApiError,
    JamsrPayConfigError,
    JamsrPayNetworkError,
    NetworkId,
    RequestOptions,
    StreamResponse,
)


class StubTransport:
    def __init__(self, handler):
        self._handler = handler
        self.requests: list[HttpRequest] = []

    def send(self, request: HttpRequest) -> HttpResponse:
        self.requests.append(request)
        return self._handler(request)

    def stream(self, request: HttpRequest) -> StreamResponse:
        raise NotImplementedError


def json_resp(payload: dict, *, status: int = 200, headers=None) -> HttpResponse:
    return HttpResponse(
        status=status,
        headers={"Content-Type": "application/json", **(headers or {})},
        body=json.dumps(payload).encode("utf-8"),
    )


class TestClientConfigAndHttp(unittest.TestCase):
    def test_environment_inference_and_validation(self) -> None:
        live = JamsrPay(api_key="apisec_live_abc")
        self.assertEqual(live.environment, "production")
        self.assertEqual(live.base_url, ENVIRONMENT_BASE_URLS["production"])

        sandbox = JamsrPay(api_key="apisec_test_xyz")
        self.assertEqual(sandbox.environment, "sandbox")
        self.assertEqual(sandbox.base_url, ENVIRONMENT_BASE_URLS["sandbox"])

        with self.assertRaises(JamsrPayConfigError):
            JamsrPay(api_key="apisec_test_123", environment="production")

        with self.assertRaises(JamsrPayConfigError):
            JamsrPay(api_key="unknown_prefix")

        local = JamsrPay(
            api_key="custom_key",
            base_url="http://localhost:8009/",
            environment="sandbox",
        )
        self.assertEqual(local.base_url, "http://localhost:8009")

    def test_requires_api_key_before_network(self) -> None:
        transport = StubTransport(lambda _r: json_resp({}))
        client = JamsrPay(environment="sandbox", transport=transport)

        with self.assertRaises(JamsrPayConfigError):
            client.invoices.create(
                pricing_amount="10.00",
                pricing_currency=FiatCurrencyId.USD,
                asset_id=AssetId.USDT,
                network_id=NetworkId.TRON_MAINNET,
            )
        with self.assertRaises(JamsrPayConfigError):
            client.payment_intents.create(
                pricing_amount="10.00",
                pricing_currency=FiatCurrencyId.USD,
            )
        self.assertEqual(len(transport.requests), 0)

    def test_retries_409_with_same_idempotency_key(self) -> None:
        attempts = 0
        sleeps: list[float] = []

        def handler(_req: HttpRequest) -> HttpResponse:
            nonlocal attempts
            attempts += 1
            if attempts == 1:
                return json_resp(
                    {
                        "title": "Conflict",
                        "status": 409,
                        "detail": "In flight",
                        "code": "IDEMPOTENCY_IN_PROGRESS",
                    },
                    status=409,
                    headers={"Retry-After": "0"},
                )
            return json_resp(
                {
                    "id": "inv_1",
                    "store_id": "str_1",
                    "status": "AWAITING_PAYMENT",
                    "asset_id": "USDT",
                    "network_id": "TRON_MAINNET",
                    "transactions": [],
                    "checkout_url": "https://pay-sandbox.jamsrpay.cloud/p/pi_1",
                },
                status=201,
            )

        transport = StubTransport(handler)
        client = JamsrPay(
            api_key="apisec_test_123",
            max_retries=2,
            transport=transport,
            sleep_fn=sleeps.append,
        )
        inv = client.invoices.create(
            pricing_amount="25.00",
            pricing_currency=FiatCurrencyId.USD,
            asset_id=AssetId.USDT,
            network_id=NetworkId.TRON_MAINNET,
        )
        self.assertEqual(inv.id, "inv_1")
        self.assertEqual(attempts, 2)
        self.assertEqual(sleeps, [0.0])
        self.assertEqual(
            transport.requests[0].headers["Idempotency-Key"],
            transport.requests[1].headers["Idempotency-Key"],
        )

    def test_does_not_retry_422_or_post_without_idempotency(self) -> None:
        transport = StubTransport(
            lambda _r: json_resp(
                {
                    "status": 422,
                    "title": "Unprocessable",
                    "detail": "Mismatch",
                    "code": "IDEMPOTENCY_KEY_REUSED",
                },
                status=422,
            )
        )
        client = JamsrPay(
            api_key="apisec_test_123",
            max_retries=3,
            transport=transport,
            sleep_fn=lambda _s: None,
        )
        with self.assertRaises(JamsrPayApiError) as ctx:
            client.invoices.create(
                pricing_amount="25.00",
                pricing_currency=FiatCurrencyId.USD,
                asset_id=AssetId.USDT,
                network_id=NetworkId.TRON_MAINNET,
                options=RequestOptions(idempotency_key="key-1"),
            )
        self.assertEqual(len(transport.requests), 1)
        self.assertFalse(ctx.exception.retryable)

        transport2 = StubTransport(
            lambda _r: json_resp({"status": 503, "code": "DOWN"}, status=503)
        )
        client2 = JamsrPay(
            api_key="apisec_test_123",
            auto_idempotency=False,
            max_retries=2,
            transport=transport2,
            sleep_fn=lambda _s: None,
        )
        with self.assertRaises(JamsrPayApiError):
            client2.payment_intents.create(
                pricing_amount="10.00", pricing_currency=FiatCurrencyId.USD
            )
        self.assertEqual(len(transport2.requests), 1)
        self.assertNotIn("Idempotency-Key", transport2.requests[0].headers)

    def test_retries_network_error_for_get(self) -> None:
        calls = 0

        def handler(_req: HttpRequest) -> HttpResponse:
            nonlocal calls
            calls += 1
            if calls == 1:
                raise JamsrPayNetworkError("timed out", is_timeout=True)
            return json_resp({"assets": []})

        client = JamsrPay(
            environment="sandbox",
            max_retries=1,
            transport=StubTransport(handler),
            sleep_fn=lambda _s: None,
        )
        self.assertEqual(client.assets.list(), [])
        self.assertEqual(calls, 2)


if __name__ == "__main__":
    unittest.main()
