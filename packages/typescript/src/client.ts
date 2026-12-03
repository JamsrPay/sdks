import {
  type Environment,
  type JamsrPayConfig,
  type ResolvedClientConfig,
  resolveClientConfig,
} from "./config.js";
import { HttpClient } from "./http.js";
import { AssetsResource } from "./resources/assets.js";
import { InvoicesResource } from "./resources/invoices.js";
import { PaymentIntentsResource } from "./resources/payment-intents.js";
import { StoreAssetsResource } from "./resources/store-assets.js";
import { webhooks } from "./webhooks.js";

/**
 * Official JamsrPay API client.
 *
 * Scoped resources:
 * - `invoices` (`POST /v1/invoices`, `GET /v1/invoices/{id}`, `GET /v1/invoices/{id}/events`)
 * - `paymentIntents` (`POST /v1/payment-intents`, `GET /v1/payment-intents/{id}`, `POST /v1/payment-intents/{id}/invoices`)
 * - `assets` (`GET /v1/assets`, `GET /v1/assets/{id}`)
 * - `storeAssets` (`GET /v1/store-assets/{store_id}`)
 * - `webhooks` (local `Webhook-Signature` HMAC-SHA256 verification & typed event parsing)
 */
export class JamsrPay {
  readonly invoices: InvoicesResource;
  readonly paymentIntents: PaymentIntentsResource;
  readonly assets: AssetsResource;
  readonly storeAssets: StoreAssetsResource;
  readonly webhooks = webhooks;

  readonly environment: Environment;
  readonly baseUrl: string;

  private readonly resolvedConfig: ResolvedClientConfig;

  constructor(config: JamsrPayConfig = {}) {
    this.resolvedConfig = resolveClientConfig(config);
    this.environment = this.resolvedConfig.environment;
    this.baseUrl = this.resolvedConfig.baseUrl;

    const http = new HttpClient(this.resolvedConfig);
    this.invoices = new InvoicesResource(http);
    this.paymentIntents = new PaymentIntentsResource(http);
    this.assets = new AssetsResource(http);
    this.storeAssets = new StoreAssetsResource(http);
  }
}
