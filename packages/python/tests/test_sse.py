import json
import unittest

from jamsrpay import (
    AsyncJamsrPay,
    HttpRequest,
    HttpResponse,
    JamsrPay,
    JamsrPayApiError,
    StreamResponse,
)


class StreamTransport:
    def __init__(self, handler):
        self._handler = handler

    def send(self, request: HttpRequest) -> HttpResponse:
        raise NotImplementedError

    def stream(self, request: HttpRequest) -> StreamResponse:
        return self._handler(request)


class TestSseStreaming(unittest.IsolatedAsyncioTestCase):
    def test_sync_sse_chunked_parsing_and_early_close(self) -> None:
        closed = False
        ev1 = {
            "invoice_id": "inv_1",
            "status": "CONFIRMING",
            "paid_amount": {
                "currency": "USDT",
                "decimals": 6,
                "atomic": "50000000",
                "formatted": "50.000000",
                "display": "50.000000 USDT",
            },
        }
        ev2 = {"invoice_id": "inv_1", "status": "PAID"}
        frame1 = f"event: invoice.update\ndata: {json.dumps(ev1)}\n\n".encode("utf-8")
        split = len(frame1) // 2

        def close_fn() -> None:
            nonlocal closed
            closed = True

        client = JamsrPay(
            environment="sandbox",
            transport=StreamTransport(
                lambda _r: StreamResponse(
                    status=200,
                    headers={"Content-Type": "text/event-stream"},
                    chunks=iter(
                        [
                            b": keep-alive\n\n",
                            frame1[:split],
                            frame1[split:],
                            f"event: invoice.update\r\ndata: {json.dumps(ev2)}\r\n\r\n".encode(
                                "utf-8"
                            ),
                        ]
                    ),
                    close=close_fn,
                )
            ),
        )

        events = list(client.invoices.stream_events("inv_1"))
        self.assertTrue(closed)
        self.assertEqual(len(events), 2)
        self.assertEqual(events[0].status, "CONFIRMING")
        self.assertEqual(events[1].status, "PAID")

    def test_sse_404_raises_api_error(self) -> None:
        client = JamsrPay(
            environment="sandbox",
            transport=StreamTransport(
                lambda _r: StreamResponse(
                    status=404,
                    headers={"Content-Type": "application/problem+json"},
                    chunks=iter(
                        [
                            json.dumps(
                                {
                                    "status": 404,
                                    "title": "Not Found",
                                    "detail": "Invoice missing",
                                    "code": "NOT_FOUND",
                                }
                            ).encode("utf-8")
                        ]
                    ),
                )
            ),
        )
        with self.assertRaises(JamsrPayApiError) as ctx:
            client.invoices.stream_events("missing")
        self.assertEqual(ctx.exception.status, 404)

    async def test_async_sse_stream(self) -> None:
        client = AsyncJamsrPay(
            environment="sandbox",
            transport=StreamTransport(
                lambda _r: StreamResponse(
                    status=200,
                    headers={},
                    chunks=iter(
                        [
                            b'event: invoice.update\ndata: {"invoice_id":"inv_1","status":"PAID"}\n\n'
                        ]
                    ),
                )
            ),
        )
        seen = []
        async for ev in client.invoices.stream_events("inv_1"):
            seen.append(ev)
        self.assertEqual([e.status for e in seen], ["PAID"])


if __name__ == "__main__":
    unittest.main()
