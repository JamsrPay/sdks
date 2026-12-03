/** Machine-readable error codes raised during local webhook verification. */
export type WebhookErrorCode =
  | "WEBHOOK_SIGNATURE_MISSING"
  | "WEBHOOK_SIGNATURE_INVALID_FORMAT"
  | "WEBHOOK_TIMESTAMP_EXPIRED"
  | "WEBHOOK_SIGNATURE_MISMATCH"
  | "WEBHOOK_INVALID_PAYLOAD";

/** Base error class for all SDK errors. */
export class JamsrPayError extends Error {
  readonly code: string;

  constructor(message: string, code = "JAMSRPAY_ERROR", options?: ErrorOptions) {
    super(message, options);
    this.name = new.target.name;
    this.code = code;
  }
}

/** Thrown when SDK configuration, credentials, or client-side arguments are invalid. */
export class JamsrPayConfigError extends JamsrPayError {
  constructor(message: string, code = "CONFIG_ERROR") {
    super(message, code);
  }
}

/** Thrown when the JamsrPay HTTP API returns a non-2xx response. */
export class JamsrPayApiError extends JamsrPayError {
  readonly status: number;
  readonly title: string | null;
  readonly detail: string | null;
  readonly type: string | null;
  readonly field: string | null;
  readonly requestId: string | null;
  readonly retryable: boolean;
  readonly retryAfterSeconds: number | null;
  readonly rawBody: unknown;

  constructor(params: {
    message: string;
    status: number;
    code: string;
    title?: string | null;
    detail?: string | null;
    type?: string | null;
    field?: string | null;
    requestId?: string | null;
    retryable?: boolean;
    retryAfterSeconds?: number | null;
    rawBody?: unknown;
  }) {
    super(params.message, params.code);
    this.status = params.status;
    this.title = params.title ?? null;
    this.detail = params.detail ?? null;
    this.type = params.type ?? null;
    this.field = params.field ?? null;
    this.requestId = params.requestId ?? null;
    this.retryable =
      params.retryable ?? isRetryableStatus(params.status);
    this.retryAfterSeconds = params.retryAfterSeconds ?? null;
    this.rawBody = params.rawBody ?? null;
  }
}

/** Thrown on network failures, request timeouts, or interrupted SSE streams. */
export class JamsrPayNetworkError extends JamsrPayError {
  readonly isTimeout: boolean;

  constructor(
    message: string,
    options?: ErrorOptions & { isTimeout?: boolean },
  ) {
    super(
      message,
      options?.isTimeout ? "REQUEST_TIMEOUT" : "NETWORK_ERROR",
      options,
    );
    this.isTimeout = options?.isTimeout ?? false;
  }
}

/** Thrown when local webhook signature or payload validation fails. */
export class JamsrPayWebhookError extends JamsrPayError {
  override readonly code: WebhookErrorCode;

  constructor(message: string, code: WebhookErrorCode) {
    super(message, code);
    this.code = code;
  }
}

/** Returns whether an HTTP status code is considered safe/eligible for retries. */
export function isRetryableStatus(status: number): boolean {
  return status === 409 || status === 429 || status >= 500;
}

/** Parses an integer-seconds `Retry-After` header value if present and valid. */
export function parseRetryAfterSeconds(
  retryAfterHeader: string | null | undefined,
): number | null {
  if (!retryAfterHeader) {
    return null;
  }
  const trimmed = retryAfterHeader.trim();
  if (/^\d+$/.test(trimmed)) {
    const parsed = Number.parseInt(trimmed, 10);
    return Number.isSafeInteger(parsed) ? parsed : null;
  }
  const dateMs = Date.parse(trimmed);
  if (!Number.isNaN(dateMs)) {
    return Math.max(0, Math.ceil((dateMs - Date.now()) / 1000));
  }
  return null;
}

function getHeaderCaseInsensitive(
  headers: Headers | Record<string, string | undefined>,
  targetName: string,
): string | null {
  if (typeof (headers as Headers).get === "function") {
    return (headers as Headers).get(targetName);
  }
  const lowerTarget = targetName.toLowerCase();
  for (const [k, v] of Object.entries(headers)) {
    if (k.toLowerCase() === lowerTarget && typeof v === "string") {
      return v;
    }
  }
  return null;
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === "object" && value !== null && !Array.isArray(value);
}

function asNonEmptyString(value: unknown): string | null {
  return typeof value === "string" && value.trim().length > 0 ? value : null;
}

/**
 * Normalizes both RFC 7807 `ProblemDetails` (`billing-service`) and
 * `ApiErrorPayload` (`asset-service`, `store-service`) into a {@link JamsrPayApiError}.
 */
export function normalizeApiError(params: {
  httpStatus: number;
  headers: Headers | Record<string, string | undefined>;
  body: unknown;
}): JamsrPayApiError {
  const { httpStatus, headers, body } = params;
  const headerRequestId = asNonEmptyString(
    getHeaderCaseInsensitive(headers, "x-request-id"),
  );
  const retryAfterSeconds = parseRetryAfterSeconds(
    getHeaderCaseInsensitive(headers, "retry-after"),
  );

  if (isRecord(body)) {
    const status =
      typeof body.status === "number" && Number.isInteger(body.status)
        ? body.status
        : httpStatus;
    const code = asNonEmptyString(body.code) ?? `HTTP_${status}`;
    const title = asNonEmptyString(body.title);
    const detail = asNonEmptyString(body.detail);
    const bodyMessage = asNonEmptyString(body.message);
    const type = asNonEmptyString(body.type);
    const field = asNonEmptyString(body.field);
    const requestId = asNonEmptyString(body.request_id) ?? headerRequestId;
    const message =
      detail ?? bodyMessage ?? title ?? `JamsrPay API error (${status})`;

    return new JamsrPayApiError({
      message,
      status,
      code,
      title,
      detail,
      type,
      field,
      requestId,
      retryable: isRetryableStatus(status),
      retryAfterSeconds,
      rawBody: body,
    });
  }

  const textBody = asNonEmptyString(body);
  return new JamsrPayApiError({
    message: textBody ?? `JamsrPay API error (${httpStatus})`,
    status: httpStatus,
    code: `HTTP_${httpStatus}`,
    requestId: headerRequestId,
    retryable: isRetryableStatus(httpStatus),
    retryAfterSeconds,
    rawBody: body,
  });
}
