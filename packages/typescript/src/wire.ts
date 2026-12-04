import type {
  AssetId,
  ConfirmationDetails,
  CreateInvoiceForPaymentInput,
  CreateInvoiceInput,
  CreatePaymentIntentInput,
  CryptoAddress,
  CryptoTransactionHash,
  ExchangeRate,
  Invoice,
  InvoiceAdditionalStatus,
  InvoiceAmounts,
  InvoicePaymentIntent,
  InvoiceRealtimeEvent,
  InvoiceStatus,
  InvoiceTransaction,
  Money,
  NetworkId,
  PaymentIntent,
  PaymentIntentStatus,
  PricingCurrency,
  StoreAsset,
  StoreBranding,
  WebhookEvent,
  WebhookMoney,
} from "./types.js";

export interface WireCryptoAddress {
  address: string;
  explorer_url?: string | null;
}

export interface WireCryptoTransactionHash {
  hash: string;
  explorer_url?: string | null;
}

export interface WireExchangeRate {
  rate: string;
  from_currency: string;
  to_currency: string;
}

export interface WireStoreBranding {
  id: string;
  display_name: string;
  logo_url?: string | null;
}

export interface WireInvoicePaymentIntent {
  id: string;
  external_id?: string | null;
  redirect_url?: string | null;
}

export interface WireInvoiceTransaction {
  transaction_id?: WireCryptoTransactionHash | null;
  block_number: number;
  amount?: Money | null;
  from_address?: WireCryptoAddress | null;
  created_at?: string | null;
}

export interface WireInvoice {
  id: string;
  store_id: string;
  payment_intent?: WireInvoicePaymentIntent | null;
  address?: WireCryptoAddress | null;
  amounts?: InvoiceAmounts | null;
  exchange_rate?: WireExchangeRate | null;
  status: InvoiceStatus;
  additional_status?: InvoiceAdditionalStatus | null;
  asset_id: AssetId;
  network_id: NetworkId;
  created_at?: string | null;
  expires_at?: string | null;
  transactions: WireInvoiceTransaction[];
  confirmations?: ConfirmationDetails | null;
  checkout_url: string;
  store?: WireStoreBranding | null;
}

export interface WirePaymentIntent {
  id: string;
  store_id: string;
  external_id?: string | null;
  pricing_amount?: Money | null;
  pricing_currency: PricingCurrency;
  redirect_url?: string | null;
  created_at?: string | null;
  expires_at?: string | null;
  status: PaymentIntentStatus;
  checkout_url: string;
  payment_title?: string | null;
  description?: string | null;
  store?: WireStoreBranding | null;
}

export interface WireInvoiceRealtimeEvent {
  invoice_id: string;
  status: InvoiceStatus;
  additional_status?: InvoiceAdditionalStatus | null;
  paid_amount?: Money | null;
  remaining_amount?: Money | null;
  timestamp?: string | null;
}

export interface WireStoreAsset {
  asset_id: AssetId;
  network_id: NetworkId;
}

export interface WireListStoreAssetsResponse {
  store_assets: WireStoreAsset[];
}

function mapOptional<TIn, TOut>(
  value: TIn | null | undefined,
  mapper: (item: TIn) => TOut,
): TOut | null | undefined {
  if (value === undefined) {
    return undefined;
  }
  if (value === null) {
    return null;
  }
  return mapper(value);
}

function assignOptional<T extends object, K extends keyof T>(
  target: T,
  key: K,
  value: T[K] | undefined,
): void {
  if (value !== undefined) {
    target[key] = value;
  }
}

function fromWireCryptoAddress(raw: WireCryptoAddress): CryptoAddress {
  const out: CryptoAddress = { address: raw.address };
  assignOptional(out, "explorerUrl", raw.explorer_url);
  return out;
}

function fromWireCryptoTransactionHash(
  raw: WireCryptoTransactionHash,
): CryptoTransactionHash {
  const out: CryptoTransactionHash = { hash: raw.hash };
  assignOptional(out, "explorerUrl", raw.explorer_url);
  return out;
}

function fromWireExchangeRate(raw: WireExchangeRate): ExchangeRate {
  return {
    rate: raw.rate,
    fromCurrency: raw.from_currency,
    toCurrency: raw.to_currency,
  };
}

function fromWireStoreBranding(raw: WireStoreBranding): StoreBranding {
  const out: StoreBranding = {
    id: raw.id,
    displayName: raw.display_name,
  };
  assignOptional(out, "logoUrl", raw.logo_url);
  return out;
}

function fromWireInvoicePaymentIntent(
  raw: WireInvoicePaymentIntent,
): InvoicePaymentIntent {
  const out: InvoicePaymentIntent = { id: raw.id };
  assignOptional(out, "externalId", raw.external_id);
  assignOptional(out, "redirectUrl", raw.redirect_url);
  return out;
}

function fromWireInvoiceTransaction(
  raw: WireInvoiceTransaction,
): InvoiceTransaction {
  const out: InvoiceTransaction = {
    blockNumber: raw.block_number,
  };
  assignOptional(
    out,
    "transactionId",
    mapOptional(raw.transaction_id, fromWireCryptoTransactionHash),
  );
  assignOptional(out, "amount", raw.amount);
  assignOptional(
    out,
    "fromAddress",
    mapOptional(raw.from_address, fromWireCryptoAddress),
  );
  assignOptional(out, "createdAt", raw.created_at);
  return out;
}

/** Converts a camelCase `CreateInvoiceInput` into `CreateInvoiceDto` wire JSON. */
export function toWireCreateInvoiceInput(
  input: CreateInvoiceInput,
): Record<string, unknown> {
  const out: Record<string, unknown> = {
    pricing_amount: input.pricingAmount,
    pricing_currency: input.pricingCurrency,
    asset_id: input.assetId,
    network_id: input.networkId,
  };
  assignOptional(out, "redirect_url", input.redirectUrl);
  assignOptional(out, "external_id", input.externalId);
  return out;
}

/** Converts a camelCase `CreatePaymentIntentInput` into `CreatePaymentIntentDto` wire JSON. */
export function toWireCreatePaymentIntentInput(
  input: CreatePaymentIntentInput,
): Record<string, unknown> {
  const out: Record<string, unknown> = {
    pricing_currency: input.pricingCurrency,
    pricing_amount: input.pricingAmount,
  };
  assignOptional(out, "external_id", input.externalId);
  assignOptional(out, "redirect_url", input.redirectUrl);
  assignOptional(out, "payment_title", input.paymentTitle);
  assignOptional(out, "description", input.description);
  return out;
}

/** Converts a camelCase `CreateInvoiceForPaymentInput` into `CreateInvoiceForPaymentIntentDto` wire JSON. */
export function toWireCreateInvoiceForPaymentInput(
  input: CreateInvoiceForPaymentInput,
): Record<string, unknown> {
  return {
    asset_id: input.assetId,
    network_id: input.networkId,
  };
}

/** Converts a wire `InvoiceDto` payload into a camelCase {@link Invoice}. */
export function fromWireInvoice(raw: WireInvoice): Invoice {
  const out: Invoice = {
    id: raw.id,
    storeId: raw.store_id,
    status: raw.status,
    assetId: raw.asset_id,
    networkId: raw.network_id,
    transactions: (raw.transactions ?? []).map(fromWireInvoiceTransaction),
    checkoutUrl: raw.checkout_url,
  };
  assignOptional(
    out,
    "paymentIntent",
    mapOptional(raw.payment_intent, fromWireInvoicePaymentIntent),
  );
  assignOptional(out, "address", mapOptional(raw.address, fromWireCryptoAddress));
  assignOptional(out, "amounts", raw.amounts);
  assignOptional(
    out,
    "exchangeRate",
    mapOptional(raw.exchange_rate, fromWireExchangeRate),
  );
  assignOptional(out, "additionalStatus", raw.additional_status);
  assignOptional(out, "createdAt", raw.created_at);
  assignOptional(out, "expiresAt", raw.expires_at);
  assignOptional(out, "confirmations", raw.confirmations);
  assignOptional(out, "store", mapOptional(raw.store, fromWireStoreBranding));
  return out;
}

/** Converts a wire `PaymentIntentDto` payload into a camelCase {@link PaymentIntent}. */
export function fromWirePaymentIntent(raw: WirePaymentIntent): PaymentIntent {
  const out: PaymentIntent = {
    id: raw.id,
    storeId: raw.store_id,
    pricingCurrency: raw.pricing_currency,
    status: raw.status,
    checkoutUrl: raw.checkout_url,
  };
  assignOptional(out, "externalId", raw.external_id);
  assignOptional(out, "pricingAmount", raw.pricing_amount);
  assignOptional(out, "redirectUrl", raw.redirect_url);
  assignOptional(out, "createdAt", raw.created_at);
  assignOptional(out, "expiresAt", raw.expires_at);
  assignOptional(out, "paymentTitle", raw.payment_title);
  assignOptional(out, "description", raw.description);
  assignOptional(out, "store", mapOptional(raw.store, fromWireStoreBranding));
  return out;
}

/** Converts a wire SSE payload into a camelCase {@link InvoiceRealtimeEvent}. */
export function fromWireInvoiceRealtimeEvent(
  raw: WireInvoiceRealtimeEvent,
): InvoiceRealtimeEvent {
  const out: InvoiceRealtimeEvent = {
    invoiceId: raw.invoice_id,
    status: raw.status,
  };
  assignOptional(out, "additionalStatus", raw.additional_status);
  assignOptional(out, "paidAmount", raw.paid_amount);
  assignOptional(out, "remainingAmount", raw.remaining_amount);
  assignOptional(out, "timestamp", raw.timestamp);
  return out;
}

/** Converts a wire `StoreAssetDto` payload into a camelCase {@link StoreAsset}. */
export function fromWireStoreAsset(raw: WireStoreAsset): StoreAsset {
  return {
    assetId: raw.asset_id,
    networkId: raw.network_id,
  };
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === "object" && value !== null && !Array.isArray(value);
}

function isString(value: unknown): value is string {
  return typeof value === "string";
}

function asWebhookMoney(value: unknown): WebhookMoney | null {
  if (
    !isRecord(value) ||
    !isString(value.atomic) ||
    typeof value.decimals !== "number"
  ) {
    return null;
  }
  const out: WebhookMoney = {
    atomic: value.atomic,
    decimals: value.decimals,
  };
  if (value.formatted !== undefined) {
    if (value.formatted !== null && !isString(value.formatted)) {
      return null;
    }
    out.formatted = value.formatted;
  }
  return out;
}

/** Validates and converts a wire `{ type, data }` webhook object to camelCase, or returns `null`. */
export function fromWireWebhookEvent(raw: unknown): WebhookEvent | null {
  if (!isRecord(raw) || !isString(raw.type) || !isRecord(raw.data)) {
    return null;
  }

  const data = raw.data;
  if (!isString(data.invoice_id) || !isString(data.store_id)) {
    return null;
  }

  switch (raw.type) {
    case "invoice.created": {
      const payableAmount = asWebhookMoney(data.payable_amount);
      if (
        !isString(data.address) ||
        !payableAmount ||
        !isString(data.payment_asset_id) ||
        !isString(data.expires_at)
      ) {
        return null;
      }
      return {
        type: "invoice.created",
        data: {
          invoiceId: data.invoice_id,
          storeId: data.store_id,
          address: data.address,
          payableAmount,
          paymentAssetId: data.payment_asset_id,
          expiresAt: data.expires_at,
        },
      };
    }

    case "invoice.payment_detected": {
      const paidAmount = asWebhookMoney(data.paid_amount);
      const remainingAmount = asWebhookMoney(data.remaining_amount);
      if (!paidAmount || !remainingAmount || !isString(data.status)) {
        return null;
      }
      const mapped: {
        invoiceId: string;
        storeId: string;
        paidAmount: WebhookMoney;
        remainingAmount: WebhookMoney;
        status: InvoiceStatus;
        additionalStatus?: InvoiceAdditionalStatus | null;
      } = {
        invoiceId: data.invoice_id,
        storeId: data.store_id,
        paidAmount,
        remainingAmount,
        status: data.status as InvoiceStatus,
      };
      assignOptional(
        mapped,
        "additionalStatus",
        data.additional_status as InvoiceAdditionalStatus | null | undefined,
      );
      return {
        type: "invoice.payment_detected",
        data: mapped,
      };
    }

    case "invoice.confirmation_started":
      return {
        type: "invoice.confirmation_started",
        data: {
          invoiceId: data.invoice_id,
          storeId: data.store_id,
        },
      };

    case "invoice.paid": {
      const paidAmount = asWebhookMoney(data.paid_amount);
      if (!paidAmount || !isString(data.status)) {
        return null;
      }
      const mapped: {
        invoiceId: string;
        storeId: string;
        paidAmount: WebhookMoney;
        status: InvoiceStatus;
        additionalStatus?: InvoiceAdditionalStatus | null;
      } = {
        invoiceId: data.invoice_id,
        storeId: data.store_id,
        paidAmount,
        status: data.status as InvoiceStatus,
      };
      assignOptional(
        mapped,
        "additionalStatus",
        data.additional_status as InvoiceAdditionalStatus | null | undefined,
      );
      return {
        type: "invoice.paid",
        data: mapped,
      };
    }

    case "invoice.expired":
      return {
        type: "invoice.expired",
        data: {
          invoiceId: data.invoice_id,
          storeId: data.store_id,
        },
      };

    default:
      return null;
  }
}
