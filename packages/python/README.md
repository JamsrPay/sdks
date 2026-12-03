# jamsrpay (Python SDK)

Official zero-dependency Python SDK for the **JamsrPay** cryptocurrency payment gateway. Supports Python 3.10+, synchronous (`JamsrPay`) and asynchronous (`AsyncJamsrPay`) usage, Server-Sent Events streaming, automatic idempotency retries, RFC 7807 error normalization, and local HMAC-SHA256 webhook verification.

## Installation

```bash
pip install jamsrpay
```

## Quick Start

```python
import os
from jamsrpay import AssetId, FiatCurrencyId, JamsrPay, NetworkId

client = JamsrPay(api_key=os.environ["JAMSRPAY_API_KEY"])

intent = client.payment_intents.create(
    pricing_amount="49.99",
    pricing_currency=FiatCurrencyId.USD,
    external_id="order_1042",
    redirect_url="https://example.com/checkout/success",
    payment_title="Order #1042",
)

invoice = client.payment_intents.create_invoice(
    intent.id,
    asset_id=AssetId.USDT,
    network_id=NetworkId.TRON_MAINNET,
)
print(invoice.checkout_url, invoice.address.address if invoice.address else None)
```

## Public Discovery & SSE Streaming

```python
public = JamsrPay(environment="sandbox")

assets = public.assets.list()
store_assets = public.store_assets.list(store_id)

for event in public.invoices.stream_events(invoice.id):
    print(event.status, event.paid_amount.display if event.paid_amount else None)
    if event.status in ("PAID", "EXPIRED"):
        break
```

## Webhook Verification

```python
from jamsrpay import JamsrPayWebhookError, construct_webhook_event

try:
    event = construct_webhook_event(
        raw_body=request_body_bytes,
        headers_or_signature=request_headers,
        secret=os.environ["JAMSRPAY_WEBHOOK_SECRET"],
    )
    print(event.type, event.data)
except JamsrPayWebhookError as exc:
    print("Invalid webhook:", exc.code, str(exc))
```

## Running Tests

```bash
PYTHONPATH=src python3 -m unittest discover -s tests -t .
```
