import type { RequestOptions } from "../config.js";
import { type HttpClient, requirePathParam } from "../http.js";
import { parseSseJsonStream } from "../sse.js";
import type {
  CreateInvoiceForPaymentInput,
  CreateInvoiceInput,
  Invoice,
  InvoiceRealtimeEvent,
} from "../types.js";
import {
  type WireInvoice,
  type WireInvoiceRealtimeEvent,
  fromWireInvoice,
  fromWireInvoiceRealtimeEvent,
  toWireCreateInvoiceForPaymentInput,
  toWireCreateInvoiceInput,
} from "../wire.js";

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
    const wire = await this.http.requestJson<WireInvoice>({
      method: "POST",
      path: "/v1/invoices",
      body: toWireCreateInvoiceInput(input),
      requiresAuth: true,
      supportsIdempotency: true,
      options,
    });
    return fromWireInvoice(wire);
  }

  /**
   * Create or reuse an invoice for a payment intent after selecting a cryptocurrency and network
   * (`POST /v1/payment-intents/{id}/invoices`). No API key required.
   */
  async createForPayment(
    paymentIntentId: string,
    input: CreateInvoiceForPaymentInput,
    options?: RequestOptions,
  ): Promise<Invoice> {
    const id = requirePathParam(paymentIntentId, "paymentIntentId");
    const wire = await this.http.requestJson<WireInvoice>({
      method: "POST",
      path: `/v1/payment-intents/${id}/invoices`,
      body: toWireCreateInvoiceForPaymentInput(input),
      requiresAuth: false,
      supportsIdempotency: true,
      options,
    });
    return fromWireInvoice(wire);
  }

  /** Retrieve an invoice by ID (publicly readable by invoice UUID). */
  async get(invoiceId: string, options?: RequestOptions): Promise<Invoice> {
    const id = requirePathParam(invoiceId, "invoiceId");
    const wire = await this.http.requestJson<WireInvoice>({
      method: "GET",
      path: `/v1/invoices/${id}`,
      requiresAuth: false,
      options,
    });
    return fromWireInvoice(wire);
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

    for await (const wireEvent of parseSseJsonStream<WireInvoiceRealtimeEvent>(
      response,
      new Set(["invoice.update", "message"]),
    )) {
      yield fromWireInvoiceRealtimeEvent(wireEvent);
    }
  }
}
