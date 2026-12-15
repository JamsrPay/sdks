import { describe, expect, test } from "bun:test";
import { JamsrPay, signWebhookPayload } from "@jamsrpay/sdk";
import { JamsrPayPaymentProvider } from "../src/provider.js";

describe("@jamsrpay/medusa-payment", () => {
  test("validates required options", () => {
    expect(() =>
      JamsrPayPaymentProvider.validateOptions({
        apiKey: "",
        webhookSecret: "whsec_test_1",
      }),
    ).toThrow();
    expect(() =>
      JamsrPayPaymentProvider.validateOptions({
        apiKey: "apisec_test_1",
        webhookSecret: "",
      }),
    ).toThrow();
  });

  test("initiates payment intent and resolves webhook action", async () => {
    const fetchMock: typeof fetch = async (input) => {
      const url =
        typeof input === "string"
          ? input
          : input instanceof URL
            ? input.toString()
            : input.url;
      if (url.endsWith("/v1/payment-intents")) {
        return new Response(
          JSON.stringify({
            id: "pay_medusa_1",
            store_id: "store_m",
            pricing_currency: "USD",
            status: "AWAITING_PAYMENT",
            checkout_url: "https://pay-sandbox.jamsrpay.com/p/pay_medusa_1",
          }),
          { status: 201, headers: { "Content-Type": "application/json" } },
        );
      }
      if (url.endsWith("/v1/invoices/inv_medusa_1")) {
        return new Response(
          JSON.stringify({
            id: "inv_medusa_1",
            store_id: "store_m",
            status: "PAID",
            asset_id: "USDT",
            network_id: "TRON_MAINNET",
            checkout_url: "https://pay-sandbox.jamsrpay.com/p/pay_medusa_1",
            amounts: {
              pricing: {
                currency: "USD",
                decimals: 2,
                atomic: "4999",
                formatted: "49.99",
                display: "49.99 USD",
              },
            },
            payment_intent: {
              id: "pay_medusa_1",
              external_id: "payses_med_99",
            },
            transactions: [],
          }),
          { status: 200, headers: { "Content-Type": "application/json" } },
        );
      }
      return new Response("{}", { status: 404 });
    };

    const sdk = new JamsrPay({
      apiKey: "apisec_test_medusa",
      fetch: fetchMock,
    });
    const provider = new JamsrPayPaymentProvider(
      {},
      {
        apiKey: "apisec_test_medusa",
        webhookSecret: "whsec_test_medusa",
        redirectUrl: "https://shop.example/done",
      },
      sdk,
    );

    const init = await provider.initiatePayment({
      amount: "49.99",
      currency_code: "usd",
      data: { session_id: "payses_med_99" },
    });
    expect(init.id).toBe("pay_medusa_1");
    expect(init.data.checkoutUrl).toBe(
      "https://pay-sandbox.jamsrpay.com/p/pay_medusa_1",
    );

    const now = 1764768000;
    const rawBody = JSON.stringify({
      type: "invoice.paid",
      data: {
        invoice_id: "inv_medusa_1",
        store_id: "store_m",
        paid_amount: {
          atomic: "50000000",
          decimals: 6,
          formatted: "50.000000",
        },
        status: "PAID",
      },
    });
    const sig = await signWebhookPayload({
      rawBody,
      secret: "whsec_test_medusa",
      timestamp: now,
    });
    const whRes = await provider.getWebhookActionAndData(
      {
        payload: {
          data: JSON.parse(rawBody),
          rawData: Buffer.from(rawBody, "utf8"),
          headers: { "Webhook-Signature": sig },
        },
      },
      now,
    );

    expect(whRes.action).toBe("captured");
    expect(whRes.data?.session_id).toBe("payses_med_99");
    expect(whRes.data?.amount).toBe("49.99");
  });
});
