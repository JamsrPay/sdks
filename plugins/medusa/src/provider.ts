import {
  AssetId,
  FiatCurrencyId,
  JamsrPay,
  JamsrPayConfigError,
  constructWebhookEvent,
  type PricingCurrency,
} from "@jamsrpay/sdk";
import type {
  InitiatePaymentInput,
  InitiatePaymentOutput,
  JamsrPayMedusaOptions,
  MedusaPaymentSessionStatus,
  ProviderWebhookPayload,
  WebhookActionResult,
} from "./types.js";

const SUPPORTED_PRICING = new Set<string>([
  ...Object.values(FiatCurrencyId),
  ...Object.values(AssetId),
]);

function formatDecimalAmount(amount: string | number): string {
  const s = typeof amount === "number" ? amount.toString() : String(amount).trim();
  if (!/^\d+(\.\d+)?$/.test(s) || Number(s) <= 0) {
    throw new JamsrPayConfigError(`Invalid Medusa payment amount '${String(amount)}'.`);
  }
  return s;
}

function resolvePricingCurrency(code: string): PricingCurrency {
  const upper = code.trim().toUpperCase();
  if (!SUPPORTED_PRICING.has(upper)) {
    throw new JamsrPayConfigError(`Unsupported JamsrPay currency '${code}'.`);
  }
  return upper as PricingCurrency;
}

export class JamsrPayPaymentProvider {
  static identifier = "jamsrpay";

  private readonly options: JamsrPayMedusaOptions;
  private readonly client: JamsrPay;

  static validateOptions(options: Partial<JamsrPayMedusaOptions>): void {
    if (!options.apiKey || options.apiKey.trim() === "") {
      throw new JamsrPayConfigError("JamsrPay Medusa provider requires `apiKey`.");
    }
    if (!options.webhookSecret || options.webhookSecret.trim() === "") {
      throw new JamsrPayConfigError("JamsrPay Medusa provider requires `webhookSecret`.");
    }
  }

  constructor(_container: Record<string, unknown>, options: JamsrPayMedusaOptions, clientOverride?: JamsrPay) {
    JamsrPayPaymentProvider.validateOptions(options);
    this.options = options;
    this.client =
      clientOverride ??
      new JamsrPay({
        apiKey: options.apiKey,
        environment: options.environment,
        baseUrl: options.baseUrl,
      });
  }

  async initiatePayment(input: InitiatePaymentInput): Promise<InitiatePaymentOutput> {
    const pricingAmount = formatDecimalAmount(input.amount);
    const pricingCurrency = resolvePricingCurrency(input.currency_code);
    const sessionId = String(input.data?.session_id ?? input.context?.idempotency_key ?? `medusa_${Date.now()}`);
    const redirectUrl =
      typeof input.data?.redirect_url === "string"
        ? input.data.redirect_url
        : this.options.redirectUrl;

    const intent = await this.client.paymentIntents.create(
      {
        pricingAmount,
        pricingCurrency,
        externalId: sessionId,
        redirectUrl: redirectUrl ?? null,
        paymentTitle: `Order Session ${sessionId}`,
      },
      { idempotencyKey: `medusa_${sessionId}_${pricingAmount}_${pricingCurrency}` },
    );

    return {
      id: intent.id,
      data: {
        paymentIntentId: intent.id,
        checkoutUrl: intent.checkoutUrl,
        pricingAmount,
        pricingCurrency,
        externalId: sessionId,
        status: intent.status,
      },
    };
  }

  async authorizePayment(input: { data?: Record<string, unknown> }): Promise<{
    status: MedusaPaymentSessionStatus;
    data: Record<string, unknown>;
  }> {
    const statusRes = await this.getPaymentStatus(input);
    return {
      status: statusRes.status,
      data: { ...(input.data ?? {}), ...statusRes.data },
    };
  }

  async capturePayment(input: { data?: Record<string, unknown> }): Promise<{ data: Record<string, unknown> }> {
    return { data: { ...(input.data ?? {}), capturedAt: new Date().toISOString() } };
  }

  async cancelPayment(input: { data?: Record<string, unknown> }): Promise<{ data: Record<string, unknown> }> {
    return { data: { ...(input.data ?? {}), canceledAt: new Date().toISOString() } };
  }

  async deletePayment(input: { data?: Record<string, unknown> }): Promise<{ data: Record<string, unknown> }> {
    return { data: input.data ?? {} };
  }

  async refundPayment(_input: { data?: Record<string, unknown>; amount: string | number }): Promise<{ data: Record<string, unknown> }> {
    throw new JamsrPayConfigError("JamsrPay does not support programmatic API refunds; issue crypto refunds from your merchant wallet.");
  }

  async retrievePayment(input: { data?: Record<string, unknown> }): Promise<{ data: Record<string, unknown> }> {
    const intentId = typeof input.data?.paymentIntentId === "string" ? input.data.paymentIntentId : undefined;
    if (!intentId) {
      return { data: input.data ?? {} };
    }
    const intent = await this.client.paymentIntents.get(intentId);
    return { data: { ...(input.data ?? {}), status: intent.status, checkoutUrl: intent.checkoutUrl } };
  }

  async updatePayment(input: InitiatePaymentInput): Promise<InitiatePaymentOutput> {
    return this.initiatePayment(input);
  }

  async getPaymentStatus(input: { data?: Record<string, unknown> }): Promise<{
    status: MedusaPaymentSessionStatus;
    data: Record<string, unknown>;
  }> {
    const invoiceId = typeof input.data?.invoiceId === "string" ? input.data.invoiceId : undefined;
    if (invoiceId) {
      const inv = await this.client.invoices.get(invoiceId);
      const mapped: MedusaPaymentSessionStatus =
        inv.status === "PAID"
          ? "captured"
          : inv.status === "CONFIRMING"
            ? "pending"
            : inv.status === "EXPIRED"
              ? "canceled"
              : "requires_more";
      return { status: mapped, data: { invoiceStatus: inv.status } };
    }

    const intentId = typeof input.data?.paymentIntentId === "string" ? input.data.paymentIntentId : undefined;
    if (!intentId) {
      return { status: "pending", data: {} };
    }
    const intent = await this.client.paymentIntents.get(intentId);
    const mapped: MedusaPaymentSessionStatus =
      intent.status === "SUCCEEDED"
        ? "captured"
        : intent.status === "EXPIRED"
          ? "canceled"
          : "requires_more";
    return { status: mapped, data: { paymentIntentStatus: intent.status } };
  }

  async getWebhookActionAndData(input: ProviderWebhookPayload, nowTimestamp?: number): Promise<WebhookActionResult> {
    const rawBody =
      input.payload.rawData instanceof Uint8Array
        ? input.payload.rawData
        : typeof input.payload.rawData === "string"
          ? input.payload.rawData
          : Buffer.from(String(input.payload.rawData ?? ""), "utf8");

    const event = await constructWebhookEvent(rawBody, input.payload.headers, this.options.webhookSecret, {
      nowTimestamp,
    });

    const invoice = await this.client.invoices.get(event.data.invoiceId);
    const sessionId = invoice.paymentIntent?.externalId ?? invoice.paymentIntent?.id ?? "";
    if (!sessionId) {
      return { action: "not_supported" };
    }

    const amount = invoice.amounts?.pricing?.formatted ?? "0";

    if (event.type === "invoice.paid" && invoice.status === "PAID") {
      return { action: "captured", data: { session_id: sessionId, amount } };
    }
    if (event.type === "invoice.payment_detected" || event.type === "invoice.confirmation_started") {
      return { action: "pending", data: { session_id: sessionId, amount } };
    }
    if (event.type === "invoice.expired" && invoice.status === "EXPIRED") {
      return { action: "canceled", data: { session_id: sessionId, amount } };
    }

    return { action: "not_supported", data: { session_id: sessionId, amount } };
  }
}
