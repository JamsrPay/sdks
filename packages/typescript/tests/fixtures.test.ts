import { readFileSync } from "node:fs";
import { describe, expect, it } from "bun:test";
import {
  AssetId,
  AssetStatus,
  AssetType,
  FiatCurrencyId,
  InvoiceAdditionalStatus,
  InvoiceStatus,
  JamsrPayWebhookError,
  NetworkId,
  PaymentIntentStatus,
  SDK_VERSION,
  constructWebhookEvent,
  normalizeApiError,
  signWebhookPayload,
  verifyWebhookSignature,
  type Money,
  type WebhookMoney,
} from "../src/index.js";

function loadJson<T>(relativePath: string): T {
  const url = new URL(relativePath, import.meta.url);
  return JSON.parse(readFileSync(url, "utf8")) as T;
}

interface WebhookFixtureFile {
  cases: Array<{
    name: string;
    secret: string;
    nowTimestamp: number;
    toleranceSeconds: number;
    signatureHeader: string;
    webhookId: string;
    webhookTimestamp: string;
    rawBody: string;
    expectedValid: boolean;
    expectedEventType: string | null;
    expectedErrorCode: string | null;
  }>;
}

interface ProblemDetailsFixtureFile {
  cases: Array<{
    name: string;
    httpStatus: number;
    headers: Record<string, string>;
    body: unknown;
    expected: {
      status: number;
      code: string;
      message: string;
      title: string | null;
      type: string | null;
      field?: string | null;
      requestId: string | null;
      retryable: boolean;
      retryAfterSeconds: number | null;
    };
  }>;
}

interface MoneyFixtureFile {
  cases: Array<{
    name: string;
    kind: "rest_money" | "webhook_money";
    json: Record<string, unknown>;
    expected: Record<string, unknown>;
  }>;
}

interface OpenApiSpec {
  paths: Record<string, unknown>;
  components: {
    schemas: Record<string, { enum?: string[] }>;
  };
}

describe("Shared conformance fixtures", () => {
  it("validates all webhook signature vectors", async () => {
    const fixture = loadJson<WebhookFixtureFile>(
      "../../../fixtures/webhook-signatures.json",
    );
    expect(fixture.cases.length).toBeGreaterThanOrEqual(8);

    for (const c of fixture.cases) {
      if (c.expectedValid) {
        const parsed = await verifyWebhookSignature(
          c.rawBody,
          c.signatureHeader,
          c.secret,
          {
            nowTimestamp: c.nowTimestamp,
            toleranceSeconds: c.toleranceSeconds,
          },
        );
        expect(parsed.signatures.length).toBeGreaterThan(0);

        const event = await constructWebhookEvent(
          c.rawBody,
          { "Webhook-Signature": c.signatureHeader },
          c.secret,
          {
            nowTimestamp: c.nowTimestamp,
            toleranceSeconds: c.toleranceSeconds,
          },
        );
        expect(event.type).toBe(c.expectedEventType!);
        expect(event.data.invoiceId.length).toBeGreaterThan(0);
        expect(event.data.storeId.length).toBeGreaterThan(0);
      } else {
        let caught: unknown;
        try {
          await constructWebhookEvent(c.rawBody, c.signatureHeader, c.secret, {
            nowTimestamp: c.nowTimestamp,
            toleranceSeconds: c.toleranceSeconds,
          });
        } catch (err) {
          caught = err;
        }
        expect(caught).toBeInstanceOf(JamsrPayWebhookError);
        expect((caught as JamsrPayWebhookError).code).toBe(
          c.expectedErrorCode!,
        );
      }
    }
  });

  it("produces matching signatures via signWebhookPayload", async () => {
    const body = '{"type":"invoice.expired","data":{"invoice_id":"inv_1","store_id":"str_1"}}';
    const secret = "whsec_test_roundtrip_secret";
    const ts = 1764768000;
    const header = await signWebhookPayload({
      rawBody: body,
      secret,
      timestamp: ts,
    });
    const event = await constructWebhookEvent(body, header, secret, {
      nowTimestamp: ts + 5,
      toleranceSeconds: 300,
    });
    expect(event.type).toBe("invoice.expired");
  });

  it("normalizes all ProblemDetails and ApiErrorPayload vectors", () => {
    const fixture = loadJson<ProblemDetailsFixtureFile>(
      "../../../fixtures/problem-details.json",
    );
    expect(fixture.cases.length).toBeGreaterThanOrEqual(6);

    for (const c of fixture.cases) {
      const err = normalizeApiError({
        httpStatus: c.httpStatus,
        headers: c.headers,
        body: c.body,
      });
      expect(err.status).toBe(c.expected.status);
      expect(err.code).toBe(c.expected.code);
      expect(err.message).toBe(c.expected.message);
      expect(err.title).toBe(c.expected.title);
      expect(err.type).toBe(c.expected.type);
      expect(err.field).toBe(c.expected.field ?? null);
      expect(err.requestId).toBe(c.expected.requestId);
      expect(err.retryable).toBe(c.expected.retryable);
      expect(err.retryAfterSeconds).toBe(c.expected.retryAfterSeconds);
    }
  });

  it("preserves exact string atomic & formatted precision in Money fixtures", () => {
    const fixture = loadJson<MoneyFixtureFile>(
      "../../../fixtures/money-serialization.json",
    );
    for (const c of fixture.cases) {
      const roundTripped = JSON.parse(JSON.stringify(c.json)) as
        | Money
        | WebhookMoney;
      expect(roundTripped).toEqual(c.expected);
      expect(typeof roundTripped.atomic).toBe("string");
      expect(roundTripped.atomic).toBe(String(c.expected.atomic));
    }
  });

  it("keeps SDK enums aligned with specs/public.openapi.json", () => {
    const spec = loadJson<OpenApiSpec>("../../../specs/public.openapi.json");
    const schemas = spec.components.schemas;

    expect(new Set(Object.values(AssetId))).toEqual(
      new Set(schemas.AssetId?.enum),
    );
    expect(new Set(Object.values(AssetId))).toEqual(
      new Set(schemas.AssetIdDto?.enum),
    );
    expect(new Set(Object.values(FiatCurrencyId))).toEqual(
      new Set(schemas.FiatCurrencyId?.enum),
    );
    expect(new Set(Object.values(NetworkId))).toEqual(
      new Set(schemas.NetworkId?.enum),
    );
    expect(new Set(Object.values(InvoiceStatus))).toEqual(
      new Set(schemas.InvoiceStatus?.enum),
    );
    expect(new Set(Object.values(InvoiceAdditionalStatus))).toEqual(
      new Set(schemas.InvoiceAdditionalStatus?.enum),
    );
    expect(new Set(Object.values(PaymentIntentStatus))).toEqual(
      new Set(schemas.PaymentIntentStatus?.enum),
    );
    expect(new Set(Object.values(AssetType))).toEqual(
      new Set(schemas.AssetTypeDto?.enum),
    );
    expect(new Set(Object.values(AssetStatus))).toEqual(
      new Set(schemas.AssetStatusDto?.enum),
    );
  });

  it("keeps SDK_VERSION synchronized with package.json", () => {
    const pkg = loadJson<{ version: string }>("../package.json");
    expect(SDK_VERSION).toBe(pkg.version);
  });
});
