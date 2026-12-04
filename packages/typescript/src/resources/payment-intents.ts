import type { RequestOptions } from "../config.js";
import { type HttpClient, requirePathParam } from "../http.js";
import type { CreatePaymentIntentInput, PaymentIntent } from "../types.js";
import {
  type WirePaymentIntent,
  fromWirePaymentIntent,
  toWireCreatePaymentIntentInput,
} from "../wire.js";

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
    const wire = await this.http.requestJson<WirePaymentIntent>({
      method: "POST",
      path: "/v1/payment-intents",
      body: toWireCreatePaymentIntentInput(input),
      requiresAuth: true,
      supportsIdempotency: true,
      options,
    });
    return fromWirePaymentIntent(wire);
  }

  /** Retrieve a payment intent by ID (publicly readable by UUID). */
  async get(
    paymentIntentId: string,
    options?: RequestOptions,
  ): Promise<PaymentIntent> {
    const id = requirePathParam(paymentIntentId, "paymentIntentId");
    const wire = await this.http.requestJson<WirePaymentIntent>({
      method: "GET",
      path: `/v1/payment-intents/${id}`,
      requiresAuth: false,
      options,
    });
    return fromWirePaymentIntent(wire);
  }
}
