import crypto from "node:crypto";

/**
 * Verifies Shopify OAuth / Embedded App query string HMAC signatures (`hmac=...`).
 */
export function verifyShopifyQueryHmac(params: URLSearchParams, apiSecret: string): boolean {
  const providedHmac = params.get("hmac");
  if (!providedHmac || !apiSecret) {
    return false;
  }

  const pairs: string[] = [];
  for (const [k, v] of params.entries()) {
    if (k === "hmac" || k === "signature") {
      continue;
    }
    pairs.push(`${k}=${v}`);
  }
  pairs.sort();
  const message = pairs.join("&");
  const expected = crypto.createHmac("sha256", apiSecret).update(message, "utf8").digest("hex");

  const a = Buffer.from(providedHmac, "utf8");
  const b = Buffer.from(expected, "utf8");
  return a.length === b.length && crypto.timingSafeEqual(a, b);
}

/**
 * Verifies Shopify Webhook HMAC header (`X-Shopify-Hmac-Sha256`, base64-encoded).
 */
export function verifyShopifyWebhookHmac(rawBody: Buffer | string, headerHmac: string | undefined, apiSecret: string): boolean {
  if (!headerHmac || !apiSecret) {
    return false;
  }
  const digest = crypto.createHmac("sha256", apiSecret).update(rawBody).digest("base64");
  const a = Buffer.from(headerHmac.trim(), "utf8");
  const b = Buffer.from(digest, "utf8");
  return a.length === b.length && crypto.timingSafeEqual(a, b);
}

/**
 * Compares decimal strings cleanly without IEEE-754 float drift.
 */
export function compareDecimalStrings(a: string, b: string): number {
  const split = (val: string): [string, string] => {
    const clean = val.trim();
    if (!/^\d+(\.\d+)?$/.test(clean)) {
      throw new Error(`Invalid decimal amount '${val}'.`);
    }
    const [intRaw, fracRaw = ""] = clean.split(".");
    const intPart = intRaw.replace(/^0+/, "") || "0";
    const fracPart = fracRaw.replace(/0+$/, "");
    return [intPart, fracPart];
  };

  const [aInt, aFrac] = split(a);
  const [bInt, bFrac] = split(b);

  const maxInt = Math.max(aInt.length, bInt.length);
  const aIP = aInt.padStart(maxInt, "0");
  const bIP = bInt.padStart(maxInt, "0");
  if (aIP !== bIP) return aIP < bIP ? -1 : 1;

  const maxFrac = Math.max(aFrac.length, bFrac.length);
  const aFP = aFrac.padEnd(maxFrac, "0");
  const bFP = bFrac.padEnd(maxFrac, "0");
  if (aFP !== bFP) return aFP < bFP ? -1 : 1;

  return 0;
}
