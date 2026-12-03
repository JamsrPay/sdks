import {
  type RequestOptions,
  type ResolvedClientConfig,
} from "./config.js";
import {
  JamsrPayConfigError,
  JamsrPayNetworkError,
  isRetryableStatus,
  normalizeApiError,
} from "./errors.js";

const MAX_IDEMPOTENCY_KEY_LENGTH = 256;
const MAX_RETRY_DELAY_MS = 30_000;
const BASE_RETRY_DELAY_MS = 250;

export interface HttpRequestSpec {
  method: "GET" | "POST";
  path: string;
  query?: Record<string, string | undefined>;
  body?: unknown;
  /** Whether a merchant secret API key (`x-api-key`) is required. */
  requiresAuth?: boolean;
  /** Whether the endpoint participates in server-side `Idempotency-Key` deduplication. */
  supportsIdempotency?: boolean;
  accept?: string;
  options?: RequestOptions;
}

/** Validates a caller-supplied path parameter and returns it URL-encoded. */
export function requirePathParam(value: string, name: string): string {
  const trimmed = value.trim();
  if (!trimmed) {
    throw new JamsrPayConfigError(`${name} is required and cannot be empty.`);
  }
  return encodeURIComponent(trimmed);
}

function buildUrl(
  baseUrl: string,
  path: string,
  query?: Record<string, string | undefined>,
): string {
  const normalizedPath = path.startsWith("/") ? path : `/${path}`;
  const url = new URL(`${baseUrl}${normalizedPath}`);
  if (query) {
    for (const [key, value] of Object.entries(query)) {
      if (value !== undefined) {
        url.searchParams.set(key, value);
      }
    }
  }
  return url.toString();
}

function resolveIdempotencyKey(
  spec: HttpRequestSpec,
  config: ResolvedClientConfig,
): string | undefined {
  const explicitKey = spec.options?.idempotencyKey;
  if (explicitKey !== undefined) {
    if (
      explicitKey.length === 0 ||
      explicitKey.length > MAX_IDEMPOTENCY_KEY_LENGTH
    ) {
      throw new JamsrPayConfigError(
        `idempotencyKey must be between 1 and ${MAX_IDEMPOTENCY_KEY_LENGTH} characters.`,
      );
    }
    return explicitKey;
  }

  if (spec.supportsIdempotency && config.autoIdempotency) {
    if (typeof globalThis.crypto?.randomUUID !== "function") {
      throw new JamsrPayConfigError(
        "crypto.randomUUID is unavailable in this runtime; pass requestOptions.idempotencyKey or disable autoIdempotency.",
      );
    }
    return globalThis.crypto.randomUUID();
  }

  return undefined;
}

function computeRetryDelayMs(
  attempt: number,
  retryAfterSeconds: number | null,
): number {
  if (retryAfterSeconds !== null && retryAfterSeconds >= 0) {
    return Math.min(retryAfterSeconds * 1000, MAX_RETRY_DELAY_MS);
  }
  const exponential = Math.min(
    BASE_RETRY_DELAY_MS * Math.pow(2, attempt),
    MAX_RETRY_DELAY_MS,
  );
  const jitter = Math.floor(Math.random() * 100);
  return Math.min(exponential + jitter, MAX_RETRY_DELAY_MS);
}

async function sleepWithAbort(
  ms: number,
  signal?: AbortSignal,
): Promise<void> {
  if (ms <= 0) {
    return;
  }
  if (signal?.aborted) {
    throw new JamsrPayNetworkError("Request aborted by caller.", {
      cause: signal.reason,
    });
  }

  await new Promise<void>((resolve, reject) => {
    const timer = globalThis.setTimeout(() => {
      signal?.removeEventListener("abort", onAbort);
      resolve();
    }, ms);

    const onAbort = () => {
      globalThis.clearTimeout(timer);
      reject(
        new JamsrPayNetworkError("Request aborted by caller.", {
          cause: signal?.reason,
        }),
      );
    };

    signal?.addEventListener("abort", onAbort, { once: true });
  });
}

async function parseErrorBody(response: Response): Promise<unknown> {
  const text = await response.text();
  if (!text) {
    return null;
  }
  try {
    return JSON.parse(text) as unknown;
  } catch {
    return text;
  }
}

/** Lightweight HTTP transport handling auth, idempotency keys, retries, and timeouts. */
export class HttpClient {
  private readonly config: ResolvedClientConfig;

  constructor(config: ResolvedClientConfig) {
    this.config = config;
  }

  async requestJson<T>(spec: HttpRequestSpec): Promise<T> {
    const response = await this.execute(spec);
    if (response.status === 204) {
      return undefined as T;
    }
    const text = await response.text();
    if (!text) {
      return undefined as T;
    }
    try {
      return JSON.parse(text) as T;
    } catch (error) {
      throw new JamsrPayNetworkError(
        `Failed to parse JSON response from ${spec.method} ${spec.path}.`,
        { cause: error },
      );
    }
  }

  async requestStream(spec: HttpRequestSpec): Promise<Response> {
    return this.execute({
      ...spec,
      accept: spec.accept ?? "text/event-stream",
    });
  }

  private async execute(spec: HttpRequestSpec): Promise<Response> {
    if (spec.requiresAuth && !this.config.apiKey) {
      throw new JamsrPayConfigError(
        `An API key is required for ${spec.method} ${spec.path}. Pass apiKey in JamsrPay config.`,
      );
    }

    const timeoutMs = spec.options?.timeoutMs ?? this.config.timeoutMs;
    if (!Number.isFinite(timeoutMs) || timeoutMs <= 0) {
      throw new JamsrPayConfigError(
        "timeoutMs must be a positive finite number.",
      );
    }

    const idempotencyKey = resolveIdempotencyKey(spec, this.config);
    const canRetry = spec.method === "GET" || idempotencyKey !== undefined;
    const maxAttempts = canRetry ? 1 + this.config.maxRetries : 1;

    const url = buildUrl(this.config.baseUrl, spec.path, spec.query);
    const headers = new Headers(this.config.defaultHeaders);
    headers.set("Accept", spec.accept ?? "application/json");
    headers.set("User-Agent", this.config.userAgent);

    if (this.config.apiKey) {
      headers.set("x-api-key", this.config.apiKey);
    }
    if (idempotencyKey !== undefined) {
      headers.set("Idempotency-Key", idempotencyKey);
    }
    if (spec.options?.headers) {
      for (const [k, v] of Object.entries(spec.options.headers)) {
        headers.set(k, v);
      }
    }

    let serializedBody: string | undefined;
    if (spec.body !== undefined) {
      headers.set("Content-Type", "application/json");
      serializedBody = JSON.stringify(spec.body);
    }

    const callerSignal = spec.options?.signal;

    for (let attempt = 0; attempt < maxAttempts; attempt++) {
      if (callerSignal?.aborted) {
        throw new JamsrPayNetworkError("Request aborted by caller.", {
          cause: callerSignal.reason,
        });
      }

      const timeoutController = new AbortController();
      let timedOut = false;
      const timer = globalThis.setTimeout(() => {
        timedOut = true;
        timeoutController.abort();
      }, timeoutMs);

      const onCallerAbort = () => {
        timeoutController.abort(callerSignal?.reason);
      };
      callerSignal?.addEventListener("abort", onCallerAbort, { once: true });

      try {
        const response = await this.config.fetch(url, {
          method: spec.method,
          headers,
          body: serializedBody,
          signal: timeoutController.signal,
        });

        if (response.ok) {
          return response;
        }

        const errorBody = await parseErrorBody(response);
        const apiError = normalizeApiError({
          httpStatus: response.status,
          headers: response.headers,
          body: errorBody,
        });

        if (
          canRetry &&
          attempt + 1 < maxAttempts &&
          isRetryableStatus(response.status)
        ) {
          const delayMs = computeRetryDelayMs(
            attempt,
            apiError.retryAfterSeconds,
          );
          await sleepWithAbort(delayMs, callerSignal);
          continue;
        }

        throw apiError;
      } catch (error) {
        if (callerSignal?.aborted) {
          throw new JamsrPayNetworkError("Request aborted by caller.", {
            cause: error,
          });
        }

        const networkError =
          error instanceof JamsrPayNetworkError
            ? error
            : timedOut
              ? new JamsrPayNetworkError(
                  `Request timed out after ${timeoutMs}ms (${spec.method} ${spec.path}).`,
                  { cause: error, isTimeout: true },
                )
              : error instanceof Error &&
                  error.name !== "JamsrPayApiError" &&
                  error.name !== "JamsrPayConfigError"
                ? new JamsrPayNetworkError(
                    `Network request failed (${spec.method} ${spec.path}): ${error.message}`,
                    { cause: error },
                  )
                : null;

        if (!networkError) {
          throw error;
        }

        if (canRetry && attempt + 1 < maxAttempts) {
          const delayMs = computeRetryDelayMs(attempt, null);
          await sleepWithAbort(delayMs, callerSignal);
          continue;
        }

        throw networkError;
      } finally {
        globalThis.clearTimeout(timer);
        callerSignal?.removeEventListener("abort", onCallerAbort);
      }
    }

    throw new JamsrPayNetworkError(
      `Request failed after ${maxAttempts} attempt(s).`,
    );
  }
}
