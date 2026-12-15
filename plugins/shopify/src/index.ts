import fs from "node:fs";
import http from "node:http";
import { createShopifyAppHandler } from "./app.js";
import { createShopifyAdminClient } from "./shopify-admin.js";
import { FileSessionStore, MemorySessionStore } from "./store.js";
import type { ShopifyPaymentsConfig } from "./types.js";

function readOptionalFile(pathEnv: string | undefined): string | undefined {
  if (!pathEnv || !fs.existsSync(pathEnv)) {
    return undefined;
  }
  return fs.readFileSync(pathEnv, "utf8");
}

export function loadConfigFromEnv(
  env: NodeJS.ProcessEnv = process.env,
): ShopifyPaymentsConfig {
  return {
    port: Number(env.PORT ?? "3100"),
    shopifyApiSecret: env.SHOPIFY_API_SECRET ?? "",
    shopifyApiVersion: env.SHOPIFY_API_VERSION ?? "2025-01",
    defaultRedirectUrl:
      env.SHOPIFY_DEFAULT_REDIRECT_URL ?? "https://pay.jamsrpay.com",
    jamsrpayDefaultLiveApiKey: env.JAMSRPAY_LIVE_API_KEY,
    jamsrpayDefaultTestApiKey: env.JAMSRPAY_TEST_API_KEY,
    jamsrpayDefaultWebhookSecret: env.JAMSRPAY_WEBHOOK_SECRET,
    jamsrpayBaseUrl: env.JAMSRPAY_BASE_URL,
    mtlsCertPem: readOptionalFile(env.SHOPIFY_MTLS_CERT_PATH),
    mtlsKeyPem: readOptionalFile(env.SHOPIFY_MTLS_KEY_PATH),
    mtlsCaPem: readOptionalFile(env.SHOPIFY_MTLS_CA_PATH),
    storagePath: env.SHOPIFY_SESSION_STORE_PATH,
  };
}

export function startServer(
  config: ShopifyPaymentsConfig = loadConfigFromEnv(),
): http.Server {
  const store = config.storagePath
    ? new FileSessionStore(config.storagePath)
    : new MemorySessionStore();
  const shopifyAdmin = createShopifyAdminClient({
    apiVersion: config.shopifyApiVersion,
    mtlsCertPem: config.mtlsCertPem,
    mtlsKeyPem: config.mtlsKeyPem,
    mtlsCaPem: config.mtlsCaPem,
  });

  const handler = createShopifyAppHandler({ config, store, shopifyAdmin });
  const server = http.createServer((req, res) => {
    void handler(req, res);
  });

  server.listen(config.port, () => {
    console.log(`JamsrPay Shopify Payments app listening on :${config.port}`);
  });
  return server;
}

if (import.meta.url === `file://${process.argv[1]}`) {
  startServer();
}
