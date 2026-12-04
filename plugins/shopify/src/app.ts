import type { IncomingMessage, ServerResponse } from "node:http";
import {
  AssetId,
  FiatCurrencyId,
  JamsrPay,
  JamsrPayWebhookError,
  constructWebhookEvent,
  type PricingCurrency,
} from "@jamsrpay/sdk";
import { compareDecimalStrings, verifyShopifyQueryHmac } from "./hmac.js";
import type { ShopifyAdminClient } from "./shopify-admin.js";
import type { SessionStore } from "./store.js";
import type {
  ShopInstallation,
  ShopifyPaymentSessionRequest,
  ShopifyPaymentsConfig,
  StoredPaymentSession,
} from "./types.js";

const SUPPORTED_CURRENCIES = new Set<string>([
  ...Object.values(FiatCurrencyId),
  ...Object.values(AssetId),
]);

export interface AppDependencies {
  config: ShopifyPaymentsConfig;
  store: SessionStore;
  shopifyAdmin: ShopifyAdminClient;
  clientFactory?: (apiKey: string, environment: "production" | "sandbox", baseUrl?: string) => JamsrPay;
  nowTimestampFn?: () => number;
}

async function readRawBody(req: IncomingMessage): Promise<Buffer> {
  const chunks: Buffer[] = [];
  for await (const chunk of req) {
    chunks.push(Buffer.isBuffer(chunk) ? chunk : Buffer.from(chunk));
  }
  return Buffer.concat(chunks);
}

function sendJson(res: ServerResponse, status: number, body: unknown): void {
  const json = JSON.stringify(body);
  res.statusCode = status;
  res.setHeader("Content-Type", "application/json; charset=utf-8");
  res.setHeader("Content-Length", Buffer.byteLength(json));
  res.end(json);
}

export function createShopifyAppHandler(deps: AppDependencies) {
  const defaultMakeClient = (apiKey: string, environment: "production" | "sandbox", baseUrl?: string) =>
    new JamsrPay({ apiKey, environment, baseUrl });

  const makeClient = deps.clientFactory ?? defaultMakeClient;

  async function handleStartSession(req: IncomingMessage, res: ServerResponse, rawBody: Buffer): Promise<void> {
    let payload: ShopifyPaymentSessionRequest;
    try {
      payload = JSON.parse(rawBody.toString("utf8")) as ShopifyPaymentSessionRequest;
    } catch {
      sendJson(res, 400, { error: "Invalid JSON body from Shopify payment session." });
      return;
    }

    const shopHeader = req.headers["shopify-shop-domain"];
    const shopDomain = (Array.isArray(shopHeader) ? shopHeader[0] : shopHeader ?? "").trim().toLowerCase();
    if (!shopDomain) {
      sendJson(res, 400, { error: "Missing Shopify-Shop-Domain header." });
      return;
    }
    if (!payload.id || !payload.gid || !payload.amount || !payload.currency) {
      sendJson(res, 400, { error: "Missing required Shopify payment session fields (id, gid, amount, currency)." });
      return;
    }

    const shop = await deps.store.getShop(shopDomain);
    const environment: "production" | "sandbox" = payload.test ? "sandbox" : "production";
    const apiKey = payload.test
      ? (shop?.jamsrpayTestApiKey ?? deps.config.jamsrpayDefaultTestApiKey ?? "")
      : (shop?.jamsrpayLiveApiKey ?? deps.config.jamsrpayDefaultLiveApiKey ?? "");

    if (!apiKey.trim()) {
      sendJson(res, 422, { error: `JamsrPay ${environment} API key is not configured for shop ${shopDomain}.` });
      return;
    }

    const upperCurrency = payload.currency.trim().toUpperCase();
    if (!SUPPORTED_CURRENCIES.has(upperCurrency)) {
      sendJson(res, 422, { error: `Unsupported currency '${payload.currency}'.` });
      return;
    }

    const cancelUrl =
      payload.payment_method?.data?.cancel_url ??
      payload.cancel_url ??
      deps.config.defaultRedirectUrl;

    const jamsrpay = makeClient(apiKey, environment, shop?.jamsrpayBaseUrl ?? deps.config.jamsrpayBaseUrl);
    const intent = await jamsrpay.paymentIntents.create(
      {
        pricingAmount: payload.amount,
        pricingCurrency: upperCurrency as PricingCurrency,
        externalId: payload.id,
        redirectUrl: cancelUrl,
        paymentTitle: `${shopDomain} Checkout (${payload.id})`,
      },
      { idempotencyKey: `shopify_${payload.id}_${payload.amount}_${upperCurrency}` },
    );

    const nowIso = new Date().toISOString();
    const record: StoredPaymentSession = {
      sessionId: payload.id,
      gid: payload.gid,
      shopDomain,
      amount: payload.amount,
      currency: upperCurrency,
      test: Boolean(payload.test),
      cancelUrl,
      jamsrpayPaymentIntentId: intent.id,
      jamsrpayCheckoutUrl: intent.checkoutUrl,
      status: "open",
      createdAt: nowIso,
      updatedAt: nowIso,
    };
    await deps.store.saveSession(record);

    sendJson(res, 201, { redirect_url: intent.checkoutUrl });
  }

  async function handleJamsrPayWebhook(req: IncomingMessage, res: ServerResponse, rawBody: Buffer, urlObj: URL): Promise<void> {
    const shopParam = (urlObj.searchParams.get("shop") ?? "").trim().toLowerCase();
    const installedShop = shopParam ? await deps.store.getShop(shopParam) : undefined;
    const webhookSecret = installedShop?.jamsrpayWebhookSecret ?? deps.config.jamsrpayDefaultWebhookSecret ?? "";

    if (!webhookSecret) {
      sendJson(res, 500, { error: "Webhook signing secret is not configured." });
      return;
    }

    const nowTs = deps.nowTimestampFn ? deps.nowTimestampFn() : undefined;
    let event;
    try {
      event = await constructWebhookEvent(rawBody, req.headers, webhookSecret, { nowTimestamp: nowTs });
    } catch (err) {
      const code = err instanceof JamsrPayWebhookError ? err.code : "WEBHOOK_INVALID";
      sendJson(res, 401, { error: (err as Error).message, code });
      return;
    }

    // Look up session or fetch invoice first using available configured credentials.
    const lookupKey =
      installedShop?.jamsrpayLiveApiKey ??
      installedShop?.jamsrpayTestApiKey ??
      deps.config.jamsrpayDefaultLiveApiKey ??
      deps.config.jamsrpayDefaultTestApiKey ??
      "";
    const lookupEnv: "production" | "sandbox" = lookupKey.startsWith("apisec_test_") ? "sandbox" : "production";
    const client = makeClient(lookupKey, lookupEnv, installedShop?.jamsrpayBaseUrl ?? deps.config.jamsrpayBaseUrl);
    const invoice = await client.invoices.get(event.data.invoiceId);

    let session = invoice.paymentIntent?.id
      ? await deps.store.getByPaymentIntentId(invoice.paymentIntent.id)
      : undefined;
    if (!session && invoice.paymentIntent?.externalId) {
      session = await deps.store.getBySessionId(invoice.paymentIntent.externalId);
    }

    if (!session) {
      sendJson(res, 404, { error: "Matching Shopify payment session not found." });
      return;
    }

    const shop = installedShop ?? (await deps.store.getShop(session.shopDomain));
    if (!shop?.shopifyAccessToken) {
      sendJson(res, 500, { error: `Missing Shopify access token for ${session.shopDomain}.` });
      return;
    }

    // Validate authoritative currency & amount
    const pricingCurrency = invoice.amounts?.pricing?.currency?.toUpperCase();
    const pricingAmount = invoice.amounts?.pricing?.formatted;
    if (pricingCurrency && pricingCurrency !== session.currency) {
      sendJson(res, 400, { error: `Currency mismatch: expected ${session.currency}, got ${pricingCurrency}.` });
      return;
    }
    if (pricingAmount && compareDecimalStrings(pricingAmount, session.amount) < 0) {
      sendJson(res, 400, { error: `Amount mismatch: expected >= ${session.amount}, got ${pricingAmount}.` });
      return;
    }

    session.jamsrpayInvoiceId = invoice.id;
    session.updatedAt = new Date().toISOString();

    if (event.type === "invoice.paid" && invoice.status === "PAID") {
      if (session.status === "resolved") {
        sendJson(res, 200, { received: true, idempotent: true, sessionId: session.sessionId });
        return;
      }
      await deps.shopifyAdmin.paymentSessionResolve(shop.shopDomain, shop.shopifyAccessToken, session.gid);
      session.status = "resolved";
      await deps.store.saveSession(session);
    } else if (event.type === "invoice.payment_detected" || event.type === "invoice.confirmation_started") {
      if (session.status === "open") {
        const pendingUntil = new Date(Date.now() + 2 * 60 * 60 * 1000).toISOString();
        await deps.shopifyAdmin.paymentSessionPending(
          shop.shopDomain,
          shop.shopifyAccessToken,
          session.gid,
          pendingUntil,
          "PARTNER_ACTION_REQUIRED",
        );
        session.status = "pending";
        await deps.store.saveSession(session);
      }
    } else if (event.type === "invoice.expired" && invoice.status === "EXPIRED") {
      if (session.status === "open" || session.status === "pending") {
        await deps.shopifyAdmin.paymentSessionReject(
          shop.shopDomain,
          shop.shopifyAccessToken,
          session.gid,
          "EXPIRED",
          "Crypto payment invoice expired before confirmation.",
        );
        session.status = "rejected";
        await deps.store.saveSession(session);
      }
    }

    sendJson(res, 200, { received: true, sessionId: session.sessionId, status: session.status });
  }

  async function handleConfigureShop(req: IncomingMessage, res: ServerResponse, rawBody: Buffer): Promise<void> {
    const authHeader = String(req.headers["x-shopify-hmac-verify"] ?? "");
    let body: ShopInstallation & { externalHandle?: string; ready?: boolean; hmacQuery?: string };
    try {
      body = JSON.parse(rawBody.toString("utf8"));
    } catch {
      sendJson(res, 400, { error: "Invalid JSON body." });
      return;
    }

    if (deps.config.shopifyApiSecret && body.hmacQuery) {
      const ok = verifyShopifyQueryHmac(new URLSearchParams(body.hmacQuery), deps.config.shopifyApiSecret);
      if (!ok) {
        sendJson(res, 401, { error: "Invalid Shopify query HMAC." });
        return;
      }
    } else if (deps.config.shopifyApiSecret && authHeader !== deps.config.shopifyApiSecret) {
      sendJson(res, 401, { error: "Missing or invalid admin verification credential." });
      return;
    }

    if (!body.shopDomain || !body.shopifyAccessToken || !body.jamsrpayWebhookSecret) {
      sendJson(res, 400, { error: "Missing shopDomain, shopifyAccessToken, or jamsrpayWebhookSecret." });
      return;
    }

    await deps.store.saveShop(body);
    await deps.shopifyAdmin.paymentsAppConfigure(
      body.shopDomain,
      body.shopifyAccessToken,
      body.externalHandle ?? `jamsrpay_${body.shopDomain}`,
      body.ready ?? true,
    );
    sendJson(res, 200, { configured: true, shopDomain: body.shopDomain });
  }

  return async (req: IncomingMessage, res: ServerResponse): Promise<void> => {
    const method = (req.method ?? "GET").toUpperCase();
    const urlObj = new URL(req.url ?? "/", "http://localhost");
    const pathname = urlObj.pathname;

    try {
      if (method === "GET" && pathname === "/healthz") {
        sendJson(res, 200, { ok: true, service: "@jamsrpay/shopify-payments" });
        return;
      }

      const rawBody = method === "POST" ? await readRawBody(req) : Buffer.alloc(0);

      if (method === "POST" && pathname === "/api/payments/session") {
        await handleStartSession(req, res, rawBody);
        return;
      }
      if (method === "POST" && pathname === "/api/webhooks/jamsrpay") {
        await handleJamsrPayWebhook(req, res, rawBody, urlObj);
        return;
      }
      if (method === "POST" && pathname === "/api/shopify/configure") {
        await handleConfigureShop(req, res, rawBody);
        return;
      }

      sendJson(res, 404, { error: `Not found: ${method} ${pathname}` });
    } catch (err) {
      sendJson(res, 500, { error: (err as Error).message });
    }
  };
}
