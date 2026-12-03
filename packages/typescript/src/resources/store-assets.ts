import type { RequestOptions } from "../config.js";
import { type HttpClient, requirePathParam } from "../http.js";
import type { ListStoreAssetsResponse, StoreAsset } from "../types.js";

/** Discover payment asset + network pairs enabled for a store (`store-service`). */
export class StoreAssetsResource {
  private readonly http: HttpClient;

  constructor(http: HttpClient) {
    this.http = http;
  }

  /**
   * List enabled `(asset_id, network_id)` pairs configured for a store
   * (`GET /v1/store-assets/{store_id}`).
   */
  async list(storeId: string, options?: RequestOptions): Promise<StoreAsset[]> {
    const id = requirePathParam(storeId, "storeId");
    const response = await this.http.requestJson<ListStoreAssetsResponse>({
      method: "GET",
      path: `/v1/store-assets/${id}`,
      requiresAuth: false,
      options,
    });
    return response.store_assets;
  }
}
