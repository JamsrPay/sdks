import { describe, expect, it } from "bun:test";
import {
  AssetId,
  FiatCurrencyId,
  JamsrPay,
  JamsrPayApiError,
  JamsrPayConfigError,
  NetworkId,
  type FetchLike,
} from "../src/index.js";

interface RecordedRequest {
  url: string;
  method: string;
  headers: Headers;
  body: unknown;
}

function createRecordingFetch(
  handler: (req: RecordedRequest) => Response | Promise<Response>,
): { fetch: FetchLike; requests: RecordedRequest[] } {
  const requests: RecordedRequest[] = [];
  const fetch: FetchLike = async (input, init) => {
    const url = typeof input === "string" ? input : input.toString();
    const method = init?.method ?? "GET";
    const headers = new Headers(init?.headers);
    const body =
      typeof init?.body === "string" ? JSON.parse(init.body) : undefined;
    const req = { url, method, headers, body };
    requests.push(req);
    return handler(req);
  };
  return { fetch, requests };
}

describe("JamsrPay resource clients", () => {
  it("creates and retrieves invoices using camelCase SDK models over snake_case wire JSON", async () => {
    const sampleWireInvoice = {
      id: "0193a8f4-2b10-7c00-8000-000000000001",
      store_id: "0193a8f4-2b10-7c00-8000-000000000099",
      payment_intent: {
        id: "0193a8f4-2b10-7c00-8000-000000000010",
        external_id: "order_123",
        redirect_url: "https://example.com/success",
      },
      address: {
        address: "TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6t",
        explorer_url:
          "https://tronscan.org/#/address/TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6t",
      },
      exchange_rate: {
        rate: "1.0001",
        from_currency: "USD",
        to_currency: "USDT",
      },
      status: "AWAITING_PAYMENT",
      asset_id: "USDT",
      network_id: "TRON_MAINNET",
      created_at: "2026-12-04T05:00:00Z",
      expires_at: "2026-12-04T05:30:00Z",
      transactions: [
        {
          transaction_id: {
            hash: "0xabc123",
            explorer_url: "https://tronscan.org/#/transaction/0xabc123",
          },
          block_number: 123456,
          from_address: {
            address: "TSender123",
            explorer_url: null,
          },
          created_at: "2026-12-04T05:05:00Z",
        },
      ],
      checkout_url:
        "https://pay-sandbox.jamsrpay.com/p/0193a8f4-2b10-7c00-8000-000000000010",
      store: {
        id: "0193a8f4-2b10-7c00-8000-000000000099",
        display_name: "Demo Store",
        logo_url: "https://cdn.jamsrpay.com/logo.png",
      },
    };

    const { fetch, requests } = createRecordingFetch(
      (req) =>
        new Response(JSON.stringify(sampleWireInvoice), {
          status: req.method === "POST" ? 201 : 200,
        }),
    );

    const client = new JamsrPay({
      apiKey: "apisec_test_secret",
      fetch,
    });

    const created = await client.invoices.create(
      {
        pricingAmount: "100.50",
        pricingCurrency: FiatCurrencyId.USD,
        assetId: AssetId.USDT,
        networkId: NetworkId.TRON_MAINNET,
        externalId: "order_123",
        redirectUrl: "https://example.com/success",
      },
      { idempotencyKey: "idem_inv_123" },
    );

    expect(created.id).toBe(sampleWireInvoice.id);
    expect(created.storeId).toBe(sampleWireInvoice.store_id);
    expect(created.assetId).toBe("USDT");
    expect(created.networkId).toBe("TRON_MAINNET");
    expect(created.checkoutUrl).toBe(sampleWireInvoice.checkout_url);
    expect(created.paymentIntent).toEqual({
      id: "0193a8f4-2b10-7c00-8000-000000000010",
      externalId: "order_123",
      redirectUrl: "https://example.com/success",
    });
    expect(created.address).toEqual({
      address: "TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6t",
      explorerUrl:
        "https://tronscan.org/#/address/TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6t",
    });
    expect(created.exchangeRate).toEqual({
      rate: "1.0001",
      fromCurrency: "USD",
      toCurrency: "USDT",
    });
    expect(created.transactions).toEqual([
      {
        transactionId: {
          hash: "0xabc123",
          explorerUrl: "https://tronscan.org/#/transaction/0xabc123",
        },
        blockNumber: 123456,
        fromAddress: {
          address: "TSender123",
          explorerUrl: null,
        },
        createdAt: "2026-12-04T05:05:00Z",
      },
    ]);
    expect(created.store).toEqual({
      id: "0193a8f4-2b10-7c00-8000-000000000099",
      displayName: "Demo Store",
      logoUrl: "https://cdn.jamsrpay.com/logo.png",
    });

    expect(requests[0]?.method).toBe("POST");
    expect(requests[0]?.url).toBe(
      "https://api-sandbox.jamsrpay.com/v1/invoices",
    );
    expect(requests[0]?.headers.get("x-api-key")).toBe("apisec_test_secret");
    expect(requests[0]?.headers.get("idempotency-key")).toBe("idem_inv_123");
    expect(requests[0]?.body).toEqual({
      pricing_amount: "100.50",
      pricing_currency: "USD",
      asset_id: "USDT",
      network_id: "TRON_MAINNET",
      external_id: "order_123",
      redirect_url: "https://example.com/success",
    });

    const fetched = await client.invoices.get(sampleWireInvoice.id);
    expect(fetched.status).toBe("AWAITING_PAYMENT");
    expect(fetched.createdAt).toBe("2026-12-04T05:00:00Z");
    expect(requests[1]?.method).toBe("GET");
    expect(requests[1]?.url).toBe(
      `https://api-sandbox.jamsrpay.com/v1/invoices/${sampleWireInvoice.id}`,
    );
  });

  it("creates payment intents, fetches them, and selects an invoice via invoices.createForPayment without an API key", async () => {
    const wireIntent = {
      id: "0193a8f4-2b10-7c00-8000-000000000020",
      store_id: "0193a8f4-2b10-7c00-8000-000000000099",
      pricing_currency: "USD",
      status: "AWAITING_PAYMENT",
      checkout_url:
        "https://pay-sandbox.jamsrpay.com/p/0193a8f4-2b10-7c00-8000-000000000020",
      payment_title: "Order #49",
      external_id: "order_49",
    };
    const wireSelectedInvoice = {
      id: "0193a8f4-2b10-7c00-8000-000000000021",
      store_id: "0193a8f4-2b10-7c00-8000-000000000099",
      status: "AWAITING_PAYMENT",
      asset_id: "BTC",
      network_id: "BTC_TESTNET",
      transactions: [],
      checkout_url: wireIntent.checkout_url,
    };

    const { fetch, requests } = createRecordingFetch((req) => {
      if (req.url.endsWith("/invoices")) {
        return new Response(JSON.stringify(wireSelectedInvoice), {
          status: 201,
        });
      }
      return new Response(JSON.stringify(wireIntent), {
        status: req.method === "POST" ? 201 : 200,
      });
    });

    const merchantClient = new JamsrPay({
      apiKey: "apisec_test_secret",
      fetch,
    });
    const createdIntent = await merchantClient.paymentIntents.create({
      pricingAmount: "49.99",
      pricingCurrency: "USD",
      paymentTitle: "Order #49",
      externalId: "order_49",
    });
    expect(createdIntent.id).toBe(wireIntent.id);
    expect(createdIntent.storeId).toBe(wireIntent.store_id);
    expect(createdIntent.pricingCurrency).toBe("USD");
    expect(createdIntent.checkoutUrl).toBe(wireIntent.checkout_url);
    expect(createdIntent.paymentTitle).toBe("Order #49");
    expect(createdIntent.externalId).toBe("order_49");
    expect(requests[0]?.body).toEqual({
      pricing_amount: "49.99",
      pricing_currency: "USD",
      payment_title: "Order #49",
      external_id: "order_49",
    });

    const publicClient = new JamsrPay({ environment: "sandbox", fetch });
    const fetchedIntent = await publicClient.paymentIntents.get(wireIntent.id);
    expect(fetchedIntent.status).toBe("AWAITING_PAYMENT");
    expect(fetchedIntent.checkoutUrl).toBe(wireIntent.checkout_url);

    const inv = await publicClient.invoices.createForPayment(wireIntent.id, {
      assetId: AssetId.BTC,
      networkId: NetworkId.BTC_TESTNET,
    });
    expect(inv.assetId).toBe("BTC");
    expect(inv.networkId).toBe("BTC_TESTNET");
    expect(requests[2]?.headers.get("x-api-key")).toBeNull();
    expect(requests[2]?.url).toBe(
      `https://api-sandbox.jamsrpay.com/v1/payment-intents/${wireIntent.id}/invoices`,
    );
    expect(requests[2]?.body).toEqual({
      asset_id: "BTC",
      network_id: "BTC_TESTNET",
    });
  });

  it("lists and gets platform assets and store assets", async () => {
    const { fetch, requests } = createRecordingFetch((req) => {
      if (req.url.endsWith("/v1/assets")) {
        return new Response(
          JSON.stringify({
            assets: [
              {
                id: "USDT",
                symbol: "USDT",
                name: "Tether",
                type: "TOKEN",
                status: "ACTIVE",
                logo: "https://cdn.jamsrpay.com/assets/usdt.svg",
              },
            ],
          }),
          { status: 200 },
        );
      }
      if (req.url.endsWith("/v1/assets/USDT")) {
        return new Response(
          JSON.stringify({
            id: "USDT",
            symbol: "USDT",
            name: "Tether",
            type: "TOKEN",
            status: "ACTIVE",
            logo: "https://cdn.jamsrpay.com/assets/usdt.svg",
          }),
          { status: 200 },
        );
      }
      if (req.url.endsWith("/v1/store-assets/store_123")) {
        return new Response(
          JSON.stringify({
            store_assets: [{ asset_id: "USDT", network_id: "TRON_MAINNET" }],
          }),
          { status: 200 },
        );
      }
      return new Response(
        JSON.stringify({ code: "NOT_FOUND", message: "Asset not found: DOGE" }),
        { status: 404 },
      );
    });

    const client = new JamsrPay({ fetch });

    const assets = await client.assets.list();
    expect(assets).toHaveLength(1);
    expect(assets[0]?.id).toBe("USDT");

    const usdt = await client.assets.get(AssetId.USDT);
    expect(usdt.name).toBe("Tether");

    const storeAssets = await client.storeAssets.list("store_123");
    expect(storeAssets).toEqual([
      { assetId: "USDT", networkId: "TRON_MAINNET" },
    ]);

    // @ts-expect-error strict AssetId rejects unknown literals at compile time
    await expect(client.assets.get("DOGE")).rejects.toBeInstanceOf(
      JamsrPayApiError,
    );
    await expect(client.storeAssets.list("   ")).rejects.toBeInstanceOf(
      JamsrPayConfigError,
    );
    expect(requests.map((r) => new URL(r.url).pathname)).toEqual([
      "/v1/assets",
      "/v1/assets/USDT",
      "/v1/store-assets/store_123",
      "/v1/assets/DOGE",
    ]);
  });
});
