import { describe, expect, test } from "bun:test";
import crypto from "node:crypto";
import { Readable } from "node:stream";
import type { IncomingMessage, ServerResponse } from "node:http";
import { JamsrPay, signWebhookPayload } from "@jamsrpay/sdk";
import { createShopifyAppHandler } from "../src/app.js";
import { createShopifyAdminClient } from "../src/shopify-admin.js";
import { MemorySessionStore } from "../src/store.js";

function invokeHandler(
  handler: (req: IncomingMessage, res: ServerResponse) => Promise<void>,
  opts: {
    method: string;
    url: string;
    headers?: Record<string, string>;
    body?: string;
  },
): Promise<{ status: number; json: Record<string, unknown> }> {
  return new Promise((resolve, reject) => {
    const reqStream = Readable.from(
      opts.body ? [Buffer.from(opts.body, "utf8")] : [],
    ) as unknown as IncomingMessage;
    reqStream.method = opts.method;
    reqStream.url = opts.url;
    reqStream.headers = opts.headers ?? {};

    const outHeaders: Record<string, string | number> = {};
    const chunks: Buffer[] = [];
    const resStub = {
      statusCode: 200,
      setHeader(name: string, val: string | number) {
        outHeaders[name.toLowerCase()] = val;
      },
      end(data?: string | Buffer) {
        if (data) chunks.push(Buffer.isBuffer(data) ? data : Buffer.from(data));
        const raw = Buffer.concat(chunks).toString("utf8");
        resolve({
          status: resStub.statusCode,
          json: raw ? JSON.parse(raw) : {},
        });
      },
    } as unknown as ServerResponse;

    handler(reqStream, resStub).catch(reject);
  });
}

describe("@jamsrpay/shopify-payments", () => {
  test("full offsite payment session -> pending -> resolve -> idempotent replay lifecycle", async () => {
    const store = new MemorySessionStore();
    await store.saveShop({
      shopDomain: "crypto-store.myshopify.com",
      shopifyAccessToken: "shpua_test_token",
      jamsrpayLiveApiKey: "apisec_live_shopify_mock",
      jamsrpayTestApiKey: "apisec_test_shopify_mock",
      jamsrpayWebhookSecret: "whsec_test_shopify",
    });

    const shopifyCalls: Array<{
      query: string;
      variables: Record<string, unknown>;
    }> = [];
    const shopifyAdmin = createShopifyAdminClient({
      apiVersion: "2025-01",
      graphqlTransport: async (_url, _headers, body) => {
        const parsed = JSON.parse(body);
        shopifyCalls.push(parsed);
        const key = parsed.query.includes("paymentSessionResolve")
          ? "paymentSessionResolve"
          : parsed.query.includes("paymentSessionPending")
            ? "paymentSessionPending"
            : parsed.query.includes("paymentSessionReject")
              ? "paymentSessionReject"
              : "paymentsAppConfigure";
        return {
          status: 200,
          body: JSON.stringify({ data: { [key]: { userErrors: [] } } }),
        };
      },
    });

    let currentInvoiceStatus: "AWAITING_PAYMENT" | "CONFIRMING" | "PAID" =
      "AWAITING_PAYMENT";
    const clientFactory = (apiKey: string, env: "production" | "sandbox") =>
      new JamsrPay({
        apiKey,
        environment: env,
        fetch: async (input) => {
          const u =
            typeof input === "string"
              ? input
              : input instanceof URL
                ? input.toString()
                : input.url;
          if (u.endsWith("/v1/payment-intents")) {
            return new Response(
              JSON.stringify({
                id: "pay_shop_1",
                store_id: "store_shop",
                pricing_currency: "USD",
                status: "AWAITING_PAYMENT",
                checkout_url: "https://pay-sandbox.jamsrpay.com/p/pay_shop_1",
              }),
              { status: 201, headers: { "Content-Type": "application/json" } },
            );
          }
          if (u.endsWith("/v1/invoices/inv_shop_1")) {
            return new Response(
              JSON.stringify({
                id: "inv_shop_1",
                store_id: "store_shop",
                status: currentInvoiceStatus,
                asset_id: "USDT",
                network_id: "TRON_MAINNET",
                checkout_url: "https://pay-sandbox.jamsrpay.com/p/pay_shop_1",
                amounts: {
                  pricing: {
                    currency: "USD",
                    decimals: 2,
                    atomic: "5500",
                    formatted: "55.00",
                    display: "55.00 USD",
                  },
                },
                payment_intent: { id: "pay_shop_1", external_id: "shpses_1" },
                transactions: [],
              }),
              { status: 200, headers: { "Content-Type": "application/json" } },
            );
          }
          return new Response("{}", { status: 404 });
        },
      });

    const now = 1764768000;
    const handler = createShopifyAppHandler({
      config: {
        port: 3100,
        shopifyApiSecret: "shpss_secret",
        shopifyApiVersion: "2025-01",
        defaultRedirectUrl: "https://pay.jamsrpay.com",
      },
      store,
      shopifyAdmin,
      clientFactory,
      nowTimestampFn: () => now,
    });

    // 1. Shopify starts payment session -> receives 201 redirect_url
    const sessionStart = await invokeHandler(handler, {
      method: "POST",
      url: "/api/payments/session",
      headers: {
        "shopify-shop-domain": "crypto-store.myshopify.com",
        "content-type": "application/json",
      },
      body: JSON.stringify({
        id: "shpses_1",
        gid: "gid://shopify/PaymentSession/1",
        amount: "55.00",
        currency: "USD",
        test: true,
        payment_method: {
          type: "offsite",
          data: { cancel_url: "https://crypto-store.myshopify.com/checkout" },
        },
      }),
    });
    expect(sessionStart.status).toBe(201);
    expect(sessionStart.json.redirect_url).toBe(
      "https://pay-sandbox.jamsrpay.com/p/pay_shop_1",
    );

    // 2. Payment detected -> calls paymentSessionPending
    currentInvoiceStatus = "CONFIRMING";
    const detBody = JSON.stringify({
      type: "invoice.payment_detected",
      data: {
        invoice_id: "inv_shop_1",
        store_id: "store_shop",
        paid_amount: {
          atomic: "55000000",
          decimals: 6,
          formatted: "55.000000",
        },
        remaining_amount: { atomic: "0", decimals: 6, formatted: "0" },
        status: "CONFIRMING",
      },
    });
    const detSig = await signWebhookPayload({
      rawBody: detBody,
      secret: "whsec_test_shopify",
      timestamp: now,
    });
    const detRes = await invokeHandler(handler, {
      method: "POST",
      url: "/api/webhooks/jamsrpay?shop=crypto-store.myshopify.com",
      headers: { "webhook-signature": detSig },
      body: detBody,
    });
    expect(detRes.status).toBe(200);
    expect(detRes.json.status).toBe("pending");
    expect(shopifyCalls.length).toBe(1);

    // 3. Invoice paid -> calls paymentSessionResolve
    currentInvoiceStatus = "PAID";
    const paidBody = JSON.stringify({
      type: "invoice.paid",
      data: {
        invoice_id: "inv_shop_1",
        store_id: "store_shop",
        paid_amount: {
          atomic: "55000000",
          decimals: 6,
          formatted: "55.000000",
        },
        status: "PAID",
      },
    });
    const paidSig = await signWebhookPayload({
      rawBody: paidBody,
      secret: "whsec_test_shopify",
      timestamp: now,
    });
    const paidRes = await invokeHandler(handler, {
      method: "POST",
      url: "/api/webhooks/jamsrpay?shop=crypto-store.myshopify.com",
      headers: { "webhook-signature": paidSig },
      body: paidBody,
    });
    expect(paidRes.status).toBe(200);
    expect(paidRes.json.status).toBe("resolved");
    expect(shopifyCalls.length).toBe(2);

    // 4. Duplicate paid webhook is idempotent (no duplicate Shopify resolve)
    const dupRes = await invokeHandler(handler, {
      method: "POST",
      url: "/api/webhooks/jamsrpay?shop=crypto-store.myshopify.com",
      headers: { "webhook-signature": paidSig },
      body: paidBody,
    });
    expect(dupRes.status).toBe(200);
    expect(dupRes.json.idempotent).toBe(true);
    expect(shopifyCalls.length).toBe(2);

    // 5. Bad signature rejected 401
    const badRes = await invokeHandler(handler, {
      method: "POST",
      url: "/api/webhooks/jamsrpay?shop=crypto-store.myshopify.com",
      headers: {
        "webhook-signature": `t=${now},v1=${crypto.randomBytes(32).toString("hex")}`,
      },
      body: paidBody,
    });
    expect(badRes.status).toBe(401);
  });
});
