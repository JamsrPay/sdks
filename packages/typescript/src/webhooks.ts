import { JamsrPayConfigError, JamsrPayWebhookError } from "./errors.js";
import type { WebhookEvent } from "./types.js";

/** Default replay-protection timestamp tolerance in seconds (5 minutes). */
export const DEFAULT_WEBHOOK_TOLERANCE_SECONDS = 300;

/** Header containers accepted by webhook verification helpers. */
export type WebhookHeaderSource =
  | string
  | Headers
  | Readonly<Record<string, string | readonly string[] | undefined>>;

export interface VerifyWebhookOptions {
  /** Maximum permitted age/skew in seconds (`0` disables timestamp enforcement). */
  toleranceSeconds?: number;
  /** Current Unix epoch timestamp in seconds (primarily for deterministic testing). */
  nowTimestamp?: number;
}

export interface ParsedWebhookSignature {
  timestamp: number;
  signatures: string[];
}

const VALID_WEBHOOK_EVENT_TYPES = new Set<string>([
  "invoice.created",
  "invoice.payment_detected",
  "invoice.confirmation_started",
  "invoice.paid",
  "invoice.expired",
]);

function getSignatureHeaderValue(source: WebhookHeaderSource): string {
  if (typeof source === "string") {
    return source.trim();
  }
  if (typeof (source as Headers).get === "function") {
    return ((source as Headers).get("webhook-signature") ?? "").trim();
  }

  for (const [key, value] of Object.entries(source)) {
    if (key.toLowerCase() === "webhook-signature") {
      if (typeof value === "string") {
        return value.trim();
      }
      if (Array.isArray(value) && typeof value[0] === "string") {
        return value[0].trim();
      }
    }
  }
  return "";
}

/** Parses `Webhook-Signature` (`t={unix_ts},v1={hex},...`). */
export function parseWebhookSignatureHeader(
  headerValue: string,
): ParsedWebhookSignature {
  const trimmed = headerValue.trim();
  if (!trimmed) {
    throw new JamsrPayWebhookError(
      "Missing Webhook-Signature header.",
      "WEBHOOK_SIGNATURE_MISSING",
    );
  }

  let timestamp: number | null = null;
  const signatures: string[] = [];

  for (const part of trimmed.split(",")) {
    const eqIndex = part.indexOf("=");
    if (eqIndex <= 0) {
      continue;
    }
    const key = part.slice(0, eqIndex).trim();
    const value = part.slice(eqIndex + 1).trim();

    if (key === "t" && /^\d+$/.test(value)) {
      const parsed = Number.parseInt(value, 10);
      if (Number.isSafeInteger(parsed)) {
        timestamp = parsed;
      }
    } else if (key === "v1" && /^[0-9a-fA-F]{64}$/.test(value)) {
      signatures.push(value.toLowerCase());
    }
  }

  if (timestamp === null || signatures.length === 0) {
    throw new JamsrPayWebhookError(
      "Malformed Webhook-Signature header. Expected `t={unix_timestamp},v1={sha256_hex}`.",
      "WEBHOOK_SIGNATURE_INVALID_FORMAT",
    );
  }

  return { timestamp, signatures };
}

function hexToBytes(hex: string): ArrayBuffer {
  const buffer = new ArrayBuffer(hex.length / 2);
  const bytes = new Uint8Array(buffer);
  for (let i = 0; i < bytes.length; i++) {
    bytes[i] = Number.parseInt(hex.slice(i * 2, i * 2 + 2), 16);
  }
  return buffer;
}

function bytesToHex(bytes: ArrayBuffer): string {
  const view = new Uint8Array(bytes);
  let out = "";
  for (const byte of view) {
    out += byte.toString(16).padStart(2, "0");
  }
  return out;
}

function toUtf8Bytes(rawBody: string | Uint8Array): ArrayBuffer {
  if (typeof rawBody === "string") {
    const encoded = new TextEncoder().encode(rawBody);
    const buffer = new ArrayBuffer(encoded.byteLength);
    new Uint8Array(buffer).set(encoded);
    return buffer;
  }
  const buffer = new ArrayBuffer(rawBody.byteLength);
  new Uint8Array(buffer).set(rawBody);
  return buffer;
}

function concatSignedPayload(
  timestamp: number,
  rawBodyBuffer: ArrayBuffer,
): ArrayBuffer {
  const prefix = new TextEncoder().encode(`${timestamp}.`);
  const buffer = new ArrayBuffer(prefix.byteLength + rawBodyBuffer.byteLength);
  const combined = new Uint8Array(buffer);
  combined.set(prefix, 0);
  combined.set(new Uint8Array(rawBodyBuffer), prefix.byteLength);
  return buffer;
}

async function importHmacKey(secret: string): Promise<CryptoKey> {
  if (!secret) {
    throw new JamsrPayConfigError("Webhook secret cannot be empty.");
  }
  if (!globalThis.crypto?.subtle) {
    throw new JamsrPayConfigError(
      "Web Crypto subtle API is unavailable in this runtime.",
    );
  }
  return globalThis.crypto.subtle.importKey(
    "raw",
    toUtf8Bytes(secret),
    { name: "HMAC", hash: "SHA-256" },
    false,
    ["sign", "verify"],
  );
}

/**
 * Generates a `Webhook-Signature` header (`t={timestamp},v1={hex}`) for testing or
 * simulating webhook deliveries.
 */
export async function signWebhookPayload(params: {
  rawBody: string | Uint8Array;
  secret: string;
  timestamp?: number;
}): Promise<string> {
  const timestamp = params.timestamp ?? Math.floor(Date.now() / 1000);
  const key = await importHmacKey(params.secret);
  const payload = concatSignedPayload(timestamp, toUtf8Bytes(params.rawBody));
  const signature = await globalThis.crypto.subtle.sign("HMAC", key, payload);
  return `t=${timestamp},v1=${bytesToHex(signature)}`;
}

/**
 * Verifies a JamsrPay `Webhook-Signature` header against the exact raw HTTP body bytes.
 * Throws {@link JamsrPayWebhookError} on missing, expired, malformed, or mismatched signatures.
 */
export async function verifyWebhookSignature(
  rawBody: string | Uint8Array,
  headersOrSignature: WebhookHeaderSource,
  secret: string,
  options: VerifyWebhookOptions = {},
): Promise<ParsedWebhookSignature> {
  const headerValue = getSignatureHeaderValue(headersOrSignature);
  const parsed = parseWebhookSignatureHeader(headerValue);

  const toleranceSeconds =
    options.toleranceSeconds ?? DEFAULT_WEBHOOK_TOLERANCE_SECONDS;
  if (!Number.isFinite(toleranceSeconds) || toleranceSeconds < 0) {
    throw new JamsrPayConfigError(
      "toleranceSeconds must be a non-negative finite number.",
    );
  }

  if (toleranceSeconds > 0) {
    const nowTimestamp =
      options.nowTimestamp ?? Math.floor(Date.now() / 1000);
    if (Math.abs(nowTimestamp - parsed.timestamp) > toleranceSeconds) {
      throw new JamsrPayWebhookError(
        `Webhook timestamp ${parsed.timestamp} is outside the ${toleranceSeconds}s tolerance window (now=${nowTimestamp}).`,
        "WEBHOOK_TIMESTAMP_EXPIRED",
      );
    }
  }

  const key = await importHmacKey(secret);
  const signedPayload = concatSignedPayload(
    parsed.timestamp,
    toUtf8Bytes(rawBody),
  );

  for (const hexSig of parsed.signatures) {
    const valid = await globalThis.crypto.subtle.verify(
      "HMAC",
      key,
      hexToBytes(hexSig),
      signedPayload,
    );
    if (valid) {
      return parsed;
    }
  }

  throw new JamsrPayWebhookError(
    "Webhook signature verification failed for all provided v1 signatures.",
    "WEBHOOK_SIGNATURE_MISMATCH",
  );
}

/**
 * Verifies the `Webhook-Signature` header against `rawBody` and returns the typed
 * {@link WebhookEvent} payload.
 */
export async function constructWebhookEvent(
  rawBody: string | Uint8Array,
  headersOrSignature: WebhookHeaderSource,
  secret: string,
  options: VerifyWebhookOptions = {},
): Promise<WebhookEvent> {
  await verifyWebhookSignature(rawBody, headersOrSignature, secret, options);

  const text =
    typeof rawBody === "string"
      ? rawBody
      : new TextDecoder("utf-8").decode(rawBody);

  let parsed: unknown;
  try {
    parsed = JSON.parse(text);
  } catch (error) {
    throw new JamsrPayWebhookError(
      `Webhook body is not valid JSON: ${error instanceof Error ? error.message : String(error)}`,
      "WEBHOOK_INVALID_PAYLOAD",
    );
  }

  if (
    typeof parsed !== "object" ||
    parsed === null ||
    typeof (parsed as { type?: unknown }).type !== "string" ||
    !VALID_WEBHOOK_EVENT_TYPES.has((parsed as { type: string }).type) ||
    typeof (parsed as { data?: unknown }).data !== "object" ||
    (parsed as { data?: unknown }).data === null
  ) {
    throw new JamsrPayWebhookError(
      "Webhook JSON payload does not match expected `{ type, data }` JamsrPay event structure.",
      "WEBHOOK_INVALID_PAYLOAD",
    );
  }

  return parsed as WebhookEvent;
}

/** Namespace of local webhook signature & payload helpers bound to `client.webhooks`. */
export const webhooks = {
  parseHeader: parseWebhookSignatureHeader,
  signPayload: signWebhookPayload,
  verifySignature: verifyWebhookSignature,
  constructEvent: constructWebhookEvent,
} as const;
