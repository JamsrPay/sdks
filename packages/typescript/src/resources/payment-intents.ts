import type { RequestOptions } from "../config.js";
import { type HttpClient, requirePathParam } from "../http.js";
import type {
  CreateInvoiceForPaymentIntentInput,
  CreatePaymentIntentInput,
  Invoice,
  PaymentIntent,
} from "../types.js";

/** Manage JamsrPay checkout payment intents. */
export class PaymentIntentsResource {
  private readonly http: HttpClient;

  constructor(http: HttpClient) {
    this.http = http;
  }

  /**
   * Create a new payment intent (requires `apiKey`).
   * Automatically attaches an `Idempotency-Key` header unless disabled in config.
   */
  async create(
    input: CreatePaymentIntentInput,
    options?: RequestOptions,
  ): Promise<PaymentIntent> {
    return this.http.requestJson<PaymentIntent>({
      method: "POST",
      path: "/v1/payment-intents",
      body: input,
      requiresAuth: true,
      supportsIdempotency: true,
      options,
    });
  }

  /** Retrieve a payment intent by ID (publicly readable by UUID). */
  async get(
    paymentIntentId: string,
    options?: RequestOptions,
  ): Promise<PaymentIntent> {
    const id = requirePathParam(paymentIntentId, "paymentIntentId");
    return this.http.requestJson<PaymentIntent>({
      method: "GET",
      path: `/v1/payment-intents/${id}`,
      requiresAuth: false,
      options,
    });
  }

  /**
   * Create or reuse an invoice for a payment intent after the payer selects a coin and network
   * (`POST /v1/payment-intents/{id}/invoices`). No API key required.
   */
  async createInvoice(
    paymentIntentId: string,
    input: CreateInvoiceForPaymentIntentInput,
    options?: RequestOptions,
  ): Promise<Invoice> {
    const id = requirePathParam(paymentIntentId, "paymentIntentId");
    return this.http.requestJson<Invoice>({
      method: "POST",
      path: `/v1/payment-intents/${id}/invoices`,
      body: input,
      requiresAuth: false,
      supportsIdempotency: true,
      options,
    });
  }
}
