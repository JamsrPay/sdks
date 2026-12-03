import type { RequestOptions } from "../config.js";
import { type HttpClient, requirePathParam } from "../http.js";
import { parseSseJsonStream } from "../sse.js";
import type {
  CreateInvoiceInput,
  Invoice,
  InvoiceRealtimeEvent,
} from "../types.js";

/** Manage JamsrPay payment invoices and realtime invoice update streams. */
export class InvoicesResource {
  private readonly http: HttpClient;

  constructor(http: HttpClient) {
    this.http = http;
  }

  /**
   * Create a new invoice atomically (requires `apiKey`).
   * Automatically attaches an `Idempotency-Key` header unless disabled in config.
   */
  async create(
    input: CreateInvoiceInput,
    options?: RequestOptions,
  ): Promise<Invoice> {
    return this.http.requestJson<Invoice>({
      method: "POST",
      path: "/v1/invoices",
      body: input,
      requiresAuth: true,
      supportsIdempotency: true,
      options,
    });
  }

  /** Retrieve an invoice by ID (publicly readable by invoice UUID). */
  async get(invoiceId: string, options?: RequestOptions): Promise<Invoice> {
    const id = requirePathParam(invoiceId, "invoiceId");
    return this.http.requestJson<Invoice>({
      method: "GET",
      path: `/v1/invoices/${id}`,
      requiresAuth: false,
      options,
    });
  }

  /**
   * Stream realtime status updates for an invoice via Server-Sent Events (`GET /v1/invoices/{id}/events`).
   * Breaking out of the `for await` loop or aborting `options.signal` closes the underlying stream.
   */
  async *streamEvents(
    invoiceId: string,
    options?: RequestOptions,
  ): AsyncGenerator<InvoiceRealtimeEvent, void, unknown> {
    const id = requirePathParam(invoiceId, "invoiceId");
    const response = await this.http.requestStream({
      method: "GET",
      path: `/v1/invoices/${id}/events`,
      requiresAuth: false,
      options,
    });

    yield* parseSseJsonStream<InvoiceRealtimeEvent>(
      response,
      new Set(["invoice.update", "message"]),
    );
  }
}
