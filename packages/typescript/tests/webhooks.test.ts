import { describe, expect, it } from "bun:test";
import {
  JamsrPay,
  JamsrPayWebhookError,
  constructWebhookEvent,
  signWebhookPayload,
  verifyWebhookSignature,
} from "../src/index.js";

describe("Webhook verification helpers", () => {
  const secret = "whsec_live_unit_test_secret";

  it("accepts Fetch Headers, case-insensitive plain objects, and Uint8Array bodies", async () => {
    const payload =
      '{"type":"invoice.confirmation_started","data":{"invoice_id":"inv_9","store_id":"str_9"}}';
    const rawBytes = new TextEncoder().encode(payload);
    const now = 1764768000;
    const sig = await signWebhookPayload({
      rawBody: rawBytes,
      secret,
      timestamp: now,
    });

    const fetchHeaders = new Headers({ "webhook-signature": sig });
    const client = new JamsrPay({ apiKey: "apisec_live_dummy" });

    const ev1 = await client.webhooks.constructEvent(
      rawBytes,
      fetchHeaders,
      secret,
      { nowTimestamp: now },
    );
    expect(ev1.type).toBe("invoice.confirmation_started");

    const ev2 = await constructWebhookEvent(
      payload,
      { "WEBHOOK-SIGNATURE": [sig] },
      secret,
      { nowTimestamp: now },
    );
    expect(ev2.data.invoiceId).toBe("inv_9");
    expect(ev2.data.storeId).toBe("str_9");
  });

  it("rejects valid signatures when event data is missing required wire fields", async () => {
    const incompleteBody = '{"type":"invoice.paid","data":{"invoice_id":"inv_1"}}';
    const now = 1764768000;
    const sig = await signWebhookPayload({
      rawBody: incompleteBody,
      secret,
      timestamp: now,
    });

    await expect(
      constructWebhookEvent(incompleteBody, sig, secret, { nowTimestamp: now }),
    ).rejects.toBeInstanceOf(JamsrPayWebhookError);
  });

  it("skips timestamp freshness check when toleranceSeconds is 0", async () => {
    const payload = '{"type":"invoice.expired","data":{"invoice_id":"inv_1","store_id":"str_1"}}';
    const oldTs = 1700000000;
    const sig = await signWebhookPayload({
      rawBody: payload,
      secret,
      timestamp: oldTs,
    });

    const parsed = await verifyWebhookSignature(payload, sig, secret, {
      toleranceSeconds: 0,
      nowTimestamp: oldTs + 99_999_999,
    });
    expect(parsed.timestamp).toBe(oldTs);
  });

  it("rejects valid signatures when JSON body does not match event schema", async () => {
    const badBody = '{"hello":"world"}';
    const now = 1764768000;
    const sig = await signWebhookPayload({
      rawBody: badBody,
      secret,
      timestamp: now,
    });

    let caught: unknown;
    try {
      await constructWebhookEvent(badBody, sig, secret, { nowTimestamp: now });
    } catch (err) {
      caught = err;
    }

    expect(caught).toBeInstanceOf(JamsrPayWebhookError);
    expect((caught as JamsrPayWebhookError).code).toBe(
      "WEBHOOK_INVALID_PAYLOAD",
    );
  });
});
