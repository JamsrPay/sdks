# @jamsrpay/sdk

Official zero-dependency TypeScript/JavaScript SDK for the **JamsrPay** crypto payment gateway. Works natively across Node.js >= 20, Bun, Deno, Cloudflare Workers, and Edge runtimes using Web Standard `fetch` and `crypto.subtle`.

## Installation

```bash
npm install @jamsrpay/sdk
# or
bun add @jamsrpay/sdk
```

## Quick Start

```ts
import { JamsrPay, NetworkId, AssetId, FiatCurrencyId } from "@jamsrpay/sdk";

// Automatically selects sandbox (`https://api-sandbox.jamsrpay.cloud`) for `apisec_test_*`
// or production (`https://api.jamsrpay.cloud`) for `apisec_live_*`.
const jamsrpay = new JamsrPay({
  apiKey: process.env.JAMSRPAY_API_KEY,
});

// 1. Create a Payment Intent (hosted checkout)
const intent = await jamsrpay.paymentIntents.create({
  pricing_amount: "49.99",
  pricing_currency: FiatCurrencyId.USD,
  external_id: "order_1042",
  redirect_url: "https://example.com/checkout/success",
  payment_title: "Order #1042",
});

// Redirect customer to `intent.checkout_url`, or select coin + network directly:
const invoice = await jamsrpay.paymentIntents.createInvoice(intent.id, {
  asset_id: AssetId.USDT,
  network_id: NetworkId.TRON_MAINNET,
});

// 2. Or create a direct Invoice atomically
const directInvoice = await jamsrpay.invoices.create(
  {
    pricing_amount: "100.50",
    pricing_currency: "USD",
    asset_id: "USDT",
    network_id: "TRON_MAINNET",
    external_id: "order_1043",
  },
  { idempotencyKey: "order_1043_attempt_1" },
);
```

## Public Discovery & Realtime Streams

```ts
// Public endpoints work even without an apiKey:
const publicClient = new JamsrPay({ environment: "sandbox" });

const assets = await publicClient.assets.list();
const usdt = await publicClient.assets.get("USDT");
const storeAssets = await publicClient.storeAssets.list(storeId);

// Stream realtime status updates over Server-Sent Events (SSE)
const controller = new AbortController();
for await (const event of publicClient.invoices.streamEvents(invoice.id, {
  signal: controller.signal,
})) {
  console.log(event.status, event.paid_amount?.display);
  if (event.status === "PAID" || event.status === "EXPIRED") {
    break;
  }
}
```

## Webhook Signature Verification

Always pass the **exact unparsed raw request body** to `constructWebhookEvent` (never re-stringify `JSON.parse(body)`):

```ts
import { constructWebhookEvent, JamsrPayWebhookError } from "@jamsrpay/sdk";

try {
  const event = await constructWebhookEvent(
    rawBody,
    request.headers,
    process.env.JAMSRPAY_WEBHOOK_SECRET!,
  );

  switch (event.type) {
    case "invoice.paid":
      console.log("Paid:", event.data.invoice_id, event.data.paid_amount.atomic);
      break;
    case "invoice.payment_detected":
      console.log("Detected:", event.data.status, event.data.remaining_amount.atomic);
      break;
    case "invoice.expired":
      console.log("Expired:", event.data.invoice_id);
      break;
  }
} catch (err) {
  if (err instanceof JamsrPayWebhookError) {
    console.error("Invalid webhook:", err.code, err.message);
  }
}
```

## Development & Tests

```bash
bun run typecheck
bun run build
bun test
```
