import { JamsrPayConfigError } from "./errors.js";

/** Target JamsrPay API environment. */
export type Environment = "production" | "sandbox";

/** Default public REST gateway base URLs per environment. */
export const ENVIRONMENT_BASE_URLS: Readonly<Record<Environment, string>> = {
  production: "https://api.jamsrpay.cloud",
  sandbox: "https://api-sandbox.jamsrpay.cloud",
} as const;

/** Supported API key prefixes used to infer the target environment. */
export const LIVE_API_KEY_PREFIX = "apisec_live_";
export const TEST_API_KEY_PREFIX = "apisec_test_";

export const DEFAULT_TIMEOUT_MS = 30_000;
export const DEFAULT_MAX_RETRIES = 2;
export const SDK_VERSION = "0.1.0";

/** Signature matching Web Standard `fetch`. */
export type FetchLike = (
  input: RequestInfo | URL,
  init?: RequestInit,
) => Promise<Response>;

/** Configuration options for {@link JamsrPay}. */
export interface JamsrPayConfig {
  /**
   * Merchant secret API key (`apisec_live_*` or `apisec_test_*`).
   * Optional when calling unauthenticated public endpoints (`assets`, `storeAssets`,
   * `invoices.get`, `invoices.streamEvents`, `paymentIntents.get`, `paymentIntents.createInvoice`).
   */
  apiKey?: string;
  /** Explicit environment override (`"production"` | `"sandbox"`). */
  environment?: Environment;
  /** Explicit API base URL override (for self-hosted gateways or local dev proxies). */
  baseUrl?: string;
  /** Per-request timeout in milliseconds. Defaults to `30000`. */
  timeoutMs?: number;
  /** Maximum automatic retries for safe/idempotent retryable failures. Defaults to `2`. */
  maxRetries?: number;
  /**
   * Automatically generate an `Idempotency-Key` UUID for mutating POST endpoints when
   * none is supplied by the caller. Defaults to `true`.
   */
  autoIdempotency?: boolean;
  /** Custom `fetch` implementation for runtimes, proxies, or tests. */
  fetch?: FetchLike;
  /** Additional default headers sent on every request. */
  defaultHeaders?: Record<string, string>;
  /** Custom `User-Agent` header value. */
  userAgent?: string;
}

/** Normalized runtime configuration produced by {@link resolveClientConfig}. */
export interface ResolvedClientConfig {
  readonly apiKey?: string;
  readonly environment: Environment;
  readonly baseUrl: string;
  readonly timeoutMs: number;
  readonly maxRetries: number;
  readonly autoIdempotency: boolean;
  readonly fetch: FetchLike;
  readonly defaultHeaders: Readonly<Record<string, string>>;
  readonly userAgent: string;
}

/** Per-request execution overrides. */
export interface RequestOptions {
  /** Optional `Idempotency-Key` (1..=256 characters) for mutating POST calls. */
  idempotencyKey?: string;
  /** Request cancellation signal. */
  signal?: AbortSignal;
  /** Per-call timeout override in milliseconds. */
  timeoutMs?: number;
  /** Additional per-call HTTP headers. */
  headers?: Record<string, string>;
}

/** Infer environment from `apisec_live_*` or `apisec_test_*`, or `null` if unknown. */
export function inferEnvironmentFromApiKey(apiKey: string): Environment | null {
  if (apiKey.startsWith(LIVE_API_KEY_PREFIX)) {
    return "production";
  }
  if (apiKey.startsWith(TEST_API_KEY_PREFIX)) {
    return "sandbox";
  }
  return null;
}

/** Validates and resolves user-supplied client options. */
export function resolveClientConfig(
  config: JamsrPayConfig = {},
): ResolvedClientConfig {
  const rawApiKey = config.apiKey?.trim();
  if (config.apiKey !== undefined && !rawApiKey) {
    throw new JamsrPayConfigError("apiKey cannot be empty or whitespace.");
  }

  const inferredEnv = rawApiKey ? inferEnvironmentFromApiKey(rawApiKey) : null;
  const customBaseUrl = config.baseUrl?.trim().replace(/\/+$/, "");

  if (config.baseUrl !== undefined && !customBaseUrl) {
    throw new JamsrPayConfigError("baseUrl cannot be empty or whitespace.");
  }

  if (
    inferredEnv !== null &&
    config.environment !== undefined &&
    inferredEnv !== config.environment &&
    !customBaseUrl
  ) {
    throw new JamsrPayConfigError(
      `API key prefix implies "${inferredEnv}" environment, which conflicts with explicit environment "${config.environment}". Pass matching credentials or specify baseUrl explicitly.`,
    );
  }

  if (
    rawApiKey &&
    inferredEnv === null &&
    config.environment === undefined &&
    !customBaseUrl
  ) {
    throw new JamsrPayConfigError(
      `Unrecognized apiKey prefix. Expected "${LIVE_API_KEY_PREFIX}*" or "${TEST_API_KEY_PREFIX}*", or specify "environment" or "baseUrl" explicitly.`,
    );
  }

  const environment: Environment =
    config.environment ?? inferredEnv ?? "production";

  const baseUrl = customBaseUrl ?? ENVIRONMENT_BASE_URLS[environment];

  const timeoutMs = config.timeoutMs ?? DEFAULT_TIMEOUT_MS;
  if (!Number.isFinite(timeoutMs) || timeoutMs <= 0) {
    throw new JamsrPayConfigError("timeoutMs must be a positive finite number.");
  }

  const maxRetries = config.maxRetries ?? DEFAULT_MAX_RETRIES;
  if (!Number.isInteger(maxRetries) || maxRetries < 0) {
    throw new JamsrPayConfigError(
      "maxRetries must be a non-negative integer.",
    );
  }

  const fetchImpl = config.fetch ?? globalThis.fetch;
  if (typeof fetchImpl !== "function") {
    throw new JamsrPayConfigError(
      "No fetch implementation available. Provide config.fetch in runtimes without global fetch.",
    );
  }

  return {
    apiKey: rawApiKey,
    environment,
    baseUrl,
    timeoutMs,
    maxRetries,
    autoIdempotency: config.autoIdempotency ?? true,
    fetch: fetchImpl.bind(globalThis),
    defaultHeaders: { ...(config.defaultHeaders ?? {}) },
    userAgent: config.userAgent ?? `@jamsrpay/sdk/${SDK_VERSION}`,
  };
}
