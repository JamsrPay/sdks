# @jamsrpay/medusa-payment

Official **Medusa v2** Payment Module Provider powered by `@jamsrpay/sdk`.

## Install
```bash
npm install @jamsrpay/medusa-payment @jamsrpay/sdk
```

Register in `medusa-config.ts`:
```ts
import { defineConfig, Modules } from "@medusajs/framework/utils";

export default defineConfig({
  modules: [
    {
      resolve: "@medusajs/medusa/payment",
      options: {
        providers: [
          {
            resolve: "@jamsrpay/medusa-payment",
            id: "jamsrpay",
            options: {
              apiKey: process.env.JAMSRPAY_API_KEY,
              webhookSecret: process.env.JAMSRPAY_WEBHOOK_SECRET,
              redirectUrl: "https://your-store.example/checkout/confirm",
            },
          },
        ],
      },
    },
  ],
});
```

## Webhook Handling
Configure your JamsrPay webhook URL to Medusa's payment webhook route (`/hooks/payment/jamsrpay_jamsrpay`). `getWebhookActionAndData` verifies `Webhook-Signature` against `rawData`, reconciles `invoices.get(invoice_id)`, and maps `invoice.paid` (`PAID`) -> `captured`.

## Test
```bash
bun test
```
