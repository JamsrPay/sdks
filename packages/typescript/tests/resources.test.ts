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
  it("creates and retrieves invoices", async () => {
    const sampleInvoice = {
      id: "0193a8f4-2b10-7c00-8000-000000000001",
      store_id: "0193a8f4-2b10-7c00-8000-000000000099",
      status: "AWAITING_PAYMENT",
      asset_id: "USDT",
      network_id: "TRON_MAINNET",
      transactions: [],
      checkout_url:
        "https://pay-sandbox.jamsrpay.cloud/p/0193a8f4-2b10-7c00-8000-000000000010",
    };

    const { fetch, requests } = createRecordingFetch((req) =>
      new Response(JSON.stringify(sampleInvoice), {
        status: req.method === "POST" ? 201 : 200,
      }),
    );

    const client = new JamsrPay({
      apiKey: "apisec_test_secret",
      fetch,
    });

    const created = await client.invoices.create(
      {
        pricing_amount: "100.50",
        pricing_currency: FiatCurrencyId.USD,
        asset_id: AssetId.USDT,
        network_id: NetworkId.TRON_MAINNET,
        external_id: "order_123",
      },
      { idempotencyKey: "idem_inv_123" },
    );

    expect(created.id).toBe(sampleInvoice.id);
    expect(requests[0]?.method).toBe("POST");
    expect(requests[0]?.url).toBe(
      "https://api-sandbox.jamsrpay.cloud/v1/invoices",
    );
    expect(requests[0]?.headers.get("x-api-key")).toBe("apisec_test_secret");
    expect(requests[0]?.headers.get("idempotency-key")).toBe("idem_inv_123");
    expect(requests[0]?.body).toEqual({
      pricing_amount: "100.50",
      pricing_currency: "USD",
      asset_id: "USDT",
      network_id: "TRON_MAINNET",
      external_id: "order_123",
    });

    const fetched = await client.invoices.get(sampleInvoice.id);
    expect(fetched.status).toBe("AWAITING_PAYMENT");
    expect(requests[1]?.method).toBe("GET");
    expect(requests[1]?.url).toBe(
      `https://api-sandbox.jamsrpay.cloud/v1/invoices/${sampleInvoice.id}`,
    );
  });

  it("creates payment intents, fetches them, and selects an invoice currency without requiring an API key", async () => {
    const intent = {
      id: "0193a8f4-2b10-7c00-8000-000000000020",
      store_id: "0193a8f4-2b10-7c00-8000-000000000099",
      pricing_currency: "USD",
      status: "AWAITING_PAYMENT",
      checkout_url:
        "https://pay-sandbox.jamsrpay.cloud/p/0193a8f4-2b10-7c00-8000-000000000020",
    };
    const selectedInvoice = {
      id: "0193a8f4-2b10-7c00-8000-000000000021",
      store_id: "0193a8f4-2b10-7c00-8000-000000000099",
      status: "AWAITING_PAYMENT",
      asset_id: "BTC",
      network_id: "BTC_TESTNET",
      transactions: [],
      checkout_url: intent.checkout_url,
    };

    const { fetch, requests } = createRecordingFetch((req) => {
      if (req.url.endsWith("/invoices")) {
        return new Response(JSON.stringify(selectedInvoice), { status: 201 });
      }
      return new Response(JSON.stringify(intent), {
        status: req.method === "POST" ? 201 : 200,
      });
    });

    const merchantClient = new JamsrPay({
      apiKey: "apisec_test_secret",
      fetch,
    });
    const createdIntent = await merchantClient.paymentIntents.create({
      pricing_amount: "49.99",
      pricing_currency: "USD",
      payment_title: "Order #49",
    });
    expect(createdIntent.id).toBe(intent.id);

    const publicClient = new JamsrPay({ environment: "sandbox", fetch });
    const fetchedIntent = await publicClient.paymentIntents.get(intent.id);
    expect(fetchedIntent.status).toBe("AWAITING_PAYMENT");

    const inv = await publicClient.paymentIntents.createInvoice(intent.id, {
      asset_id: AssetId.BTC,
      network_id: NetworkId.BTC_TESTNET,
    });
    expect(inv.asset_id).toBe("BTC");
    expect(requests[2]?.headers.get("x-api-key")).toBeNull();
    expect(requests[2]?.url).toBe(
      `https://api-sandbox.jamsrpay.cloud/v1/payment-intents/${intent.id}/invoices`,
    );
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
                logo: "https://cdn.jamsrpay.cloud/assets/usdt.svg",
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
            logo: "https://cdn.jamsrpay.cloud/assets/usdt.svg",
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
      { asset_id: "USDT", network_id: "TRON_MAINNET" },
    ]);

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
