import type { RequestOptions } from "../config.js";
import { type HttpClient, requirePathParam } from "../http.js";
import type { Asset, AssetId, ListAssetsResponse } from "../types.js";

/** Discover platform-supported cryptocurrencies (`asset-service`). */
export class AssetsResource {
  private readonly http: HttpClient;

  constructor(http: HttpClient) {
    this.http = http;
  }

  /** List active cryptocurrencies supported by the platform (`GET /v1/assets`). */
  async list(options?: RequestOptions): Promise<Asset[]> {
    const response = await this.http.requestJson<ListAssetsResponse>({
      method: "GET",
      path: "/v1/assets",
      requiresAuth: false,
      options,
    });
    return response.assets;
  }

  /** Retrieve details for a single platform asset by ID (`GET /v1/assets/{id}`). */
  async get(
    assetId: AssetId | (string & {}),
    options?: RequestOptions,
  ): Promise<Asset> {
    const id = requirePathParam(assetId, "assetId");
    return this.http.requestJson<Asset>({
      method: "GET",
      path: `/v1/assets/${id}`,
      requiresAuth: false,
      options,
    });
  }
}
