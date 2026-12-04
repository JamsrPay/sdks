import { describe, expect, it } from "bun:test";
import {
  ENVIRONMENT_BASE_URLS,
  JamsrPay,
  JamsrPayApiError,
  JamsrPayConfigError,
  JamsrPayNetworkError,
  type FetchLike,
} from "../src/index.js";

function jsonResponse(
  body: unknown,
  init: { status?: number; headers?: Record<string, string> } = {},
): Response {
  return new Response(JSON.stringify(body), {
    status: init.status ?? 200,
    headers: {
      "Content-Type": "application/json",
      ...(init.headers ?? {}),
    },
  });
}

describe("JamsrPay client configuration & HTTP transport", () => {
  it("infers production and sandbox environments from API key prefixes", () => {
    const live = new JamsrPay({ apiKey: "apisec_live_abc123" });
    expect(live.environment).toBe("production");
    expect(live.baseUrl).toBe(ENVIRONMENT_BASE_URLS.production);

    const sandbox = new JamsrPay({ apiKey: "apisec_test_xyz789" });
    expect(sandbox.environment).toBe("sandbox");
    expect(sandbox.baseUrl).toBe(ENVIRONMENT_BASE_URLS.sandbox);
  });

  it("rejects mismatched key prefix and environment when baseUrl is unset", () => {
    expect(
      () =>
        new JamsrPay({
          apiKey: "apisec_test_123",
          environment: "production",
        }),
    ).toThrow(JamsrPayConfigError);

    expect(
      () =>
        new JamsrPay({
          apiKey: "apisec_live_123",
          environment: "sandbox",
        }),
    ).toThrow(JamsrPayConfigError);
  });

  it("allows custom baseUrl override with explicit environment or custom prefix", () => {
    const local = new JamsrPay({
      apiKey: "custom_prefix_key",
      baseUrl: "http://localhost:8009/",
      environment: "sandbox",
    });
    expect(local.baseUrl).toBe("http://localhost:8009");
    expect(local.environment).toBe("sandbox");
  });

  it("rejects unrecognized key prefixes without explicit environment or baseUrl", () => {
    expect(() => new JamsrPay({ apiKey: "unknown_key" })).toThrow(
      JamsrPayConfigError,
    );
  });

  it("fails fast without making network calls when apiKey is missing on auth-required endpoints", async () => {
    let called = false;
    const mockFetch: FetchLike = async () => {
      called = true;
      return jsonResponse({});
    };

    const client = new JamsrPay({ environment: "sandbox", fetch: mockFetch });

    await expect(
      client.invoices.create({
        pricingAmount: "10.00",
        pricingCurrency: "USD",
        assetId: "USDT",
        networkId: "TRON_MAINNET",
      }),
    ).rejects.toBeInstanceOf(JamsrPayConfigError);

    await expect(
      client.paymentIntents.create({
        pricingAmount: "10.00",
        pricingCurrency: "USD",
      }),
    ).rejects.toBeInstanceOf(JamsrPayConfigError);

    expect(called).toBe(false);
  });

  it("retries 409 idempotency conflicts using the same Idempotency-Key", async () => {
    const seenKeys: Array<string | null> = [];
    let attempt = 0;

    const mockFetch: FetchLike = async (_url, init) => {
      attempt += 1;
      const headers = new Headers(init?.headers);
      seenKeys.push(headers.get("Idempotency-Key"));

      if (attempt === 1) {
        return jsonResponse(
          {
            type: "https://errors.jamsrpay.com/conflict",
            title: "Conflict",
            status: 409,
            detail: "Request in progress",
            code: "IDEMPOTENCY_IN_PROGRESS",
          },
          { status: 409, headers: { "Retry-After": "0" } },
        );
      }

      return jsonResponse(
        {
          id: "inv_1",
          store_id: "str_1",
          status: "AWAITING_PAYMENT",
          asset_id: "USDT",
          network_id: "TRON_MAINNET",
          transactions: [],
          checkout_url: "https://pay-sandbox.jamsrpay.cloud/p/pi_1",
        },
        { status: 201 },
      );
    };

    const client = new JamsrPay({
      apiKey: "apisec_test_123",
      maxRetries: 2,
      fetch: mockFetch,
    });

    const invoice = await client.invoices.create({
      pricingAmount: "25.00",
      pricingCurrency: "USD",
      assetId: "USDT",
      networkId: "TRON_MAINNET",
    });

    expect(attempt).toBe(2);
    expect(invoice.id).toBe("inv_1");
    expect(invoice.storeId).toBe("str_1");
    expect(seenKeys[0]).toBeTruthy();
    expect(seenKeys[0]).toBe(seenKeys[1]);
  });

  it("does not retry non-retryable 422 responses", async () => {
    let attempts = 0;
    const mockFetch: FetchLike = async () => {
      attempts += 1;
      return jsonResponse(
        {
          title: "Unprocessable Entity",
          status: 422,
          detail: "Idempotency-Key payload mismatch",
          code: "IDEMPOTENCY_KEY_REUSED",
          request_id: "req_422",
        },
        { status: 422 },
      );
    };

    const client = new JamsrPay({
      apiKey: "apisec_test_123",
      maxRetries: 3,
      fetch: mockFetch,
    });

    let caught: unknown;
    try {
      await client.invoices.create(
        {
          pricingAmount: "25.00",
          pricingCurrency: "USD",
          assetId: "USDT",
          networkId: "TRON_MAINNET",
        },
        { idempotencyKey: "fixed-key" },
      );
    } catch (err) {
      caught = err;
    }

    expect(attempts).toBe(1);
    expect(caught).toBeInstanceOf(JamsrPayApiError);
    expect((caught as JamsrPayApiError).code).toBe("IDEMPOTENCY_KEY_REUSED");
    expect((caught as JamsrPayApiError).retryable).toBe(false);
  });

  it("does not retry POST calls when autoIdempotency is disabled and no key is supplied", async () => {
    let attempts = 0;
    const mockFetch: FetchLike = async (_url, init) => {
      attempts += 1;
      const headers = new Headers(init?.headers);
      expect(headers.get("Idempotency-Key")).toBeNull();
      return jsonResponse(
        {
          status: 503,
          title: "Service Unavailable",
          detail: "Try again",
          code: "SERVICE_UNAVAILABLE",
        },
        { status: 503 },
      );
    };

    const client = new JamsrPay({
      apiKey: "apisec_test_123",
      autoIdempotency: false,
      maxRetries: 2,
      fetch: mockFetch,
    });

    await expect(
      client.paymentIntents.create({
        pricingAmount: "10.00",
        pricingCurrency: "USD",
      }),
    ).rejects.toBeInstanceOf(JamsrPayApiError);
    expect(attempts).toBe(1);
  });

  it("validates idempotencyKey length constraints", async () => {
    const client = new JamsrPay({
      apiKey: "apisec_test_123",
      fetch: async () => jsonResponse({}),
    });

    await expect(
      client.paymentIntents.create(
        { pricingAmount: "10.00", pricingCurrency: "USD" },
        { idempotencyKey: "" },
      ),
    ).rejects.toBeInstanceOf(JamsrPayConfigError);

    await expect(
      client.paymentIntents.create(
        { pricingAmount: "10.00", pricingCurrency: "USD" },
        { idempotencyKey: "a".repeat(257) },
      ),
    ).rejects.toBeInstanceOf(JamsrPayConfigError);
  });

  it("throws JamsrPayNetworkError with isTimeout=true when request exceeds timeoutMs", async () => {
    const slowFetch: FetchLike = async (_url, init) =>
      new Promise<Response>((_resolve, reject) => {
        init?.signal?.addEventListener("abort", () => {
          reject(new DOMException("Aborted", "AbortError"));
        });
      });

    const client = new JamsrPay({
      environment: "sandbox",
      timeoutMs: 25,
      maxRetries: 0,
      fetch: slowFetch,
    });

    let caught: unknown;
    try {
      await client.assets.list();
    } catch (err) {
      caught = err;
    }

    expect(caught).toBeInstanceOf(JamsrPayNetworkError);
    expect((caught as JamsrPayNetworkError).isTimeout).toBe(true);
    expect((caught as JamsrPayNetworkError).code).toBe("REQUEST_TIMEOUT");
  });
});
