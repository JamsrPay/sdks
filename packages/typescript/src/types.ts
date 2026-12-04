/** Supported platform payment cryptocurrency identifiers. */
export const AssetId = {
  TRX: "TRX",
  USDT: "USDT",
  BNB: "BNB",
  USDC: "USDC",
  DAI: "DAI",
  EURC: "EURC",
  ETH: "ETH",
  POL: "POL",
  BTC: "BTC",
  LTC: "LTC",
  SOL: "SOL",
} as const;
export type AssetId = (typeof AssetId)[keyof typeof AssetId];

/** Supported fiat pricing currency identifiers. */
export const FiatCurrencyId = {
  USD: "USD",
  EUR: "EUR",
  GBP: "GBP",
  INR: "INR",
  CAD: "CAD",
  CHF: "CHF",
  HKD: "HKD",
  ILS: "ILS",
  JPY: "JPY",
  PHP: "PHP",
} as const;
export type FiatCurrencyId =
  (typeof FiatCurrencyId)[keyof typeof FiatCurrencyId];

/** Currency used to price an invoice or payment intent (fiat or crypto). */
export type PricingCurrency = FiatCurrencyId | AssetId;

/** Canonical blockchain network identifiers. */
export const NetworkId = {
  TRON_MAINNET: "TRON_MAINNET",
  TRON_NILE: "TRON_NILE",
  BSC_MAINNET: "BSC_MAINNET",
  BSC_TESTNET: "BSC_TESTNET",
  ETH_MAINNET: "ETH_MAINNET",
  ETH_SEPOLIA: "ETH_SEPOLIA",
  POL_MAINNET: "POL_MAINNET",
  POL_AMOY: "POL_AMOY",
  BTC_MAINNET: "BTC_MAINNET",
  BTC_TESTNET: "BTC_TESTNET",
  LTC_MAINNET: "LTC_MAINNET",
  LTC_TESTNET: "LTC_TESTNET",
  SOL_MAINNET: "SOL_MAINNET",
  SOL_DEVNET: "SOL_DEVNET",
} as const;
export type NetworkId = (typeof NetworkId)[keyof typeof NetworkId];

/** Lifecycle status of an invoice. */
export const InvoiceStatus = {
  AWAITING_PAYMENT: "AWAITING_PAYMENT",
  PAID: "PAID",
  CONFIRMING: "CONFIRMING",
  EXPIRED: "EXPIRED",
} as const;
export type InvoiceStatus = (typeof InvoiceStatus)[keyof typeof InvoiceStatus];

/** Secondary settlement classification on an invoice. */
export const InvoiceAdditionalStatus = {
  OVERPAID: "OVERPAID",
  PARTIALLY_PAID: "PARTIALLY_PAID",
  MARKED_PAID: "MARKED_PAID",
} as const;
export type InvoiceAdditionalStatus =
  (typeof InvoiceAdditionalStatus)[keyof typeof InvoiceAdditionalStatus];

/** Lifecycle status of a payment intent. */
export const PaymentIntentStatus = {
  AWAITING_PAYMENT: "AWAITING_PAYMENT",
  SUCCEEDED: "SUCCEEDED",
  EXPIRED: "EXPIRED",
} as const;
export type PaymentIntentStatus =
  (typeof PaymentIntentStatus)[keyof typeof PaymentIntentStatus];

/** Asset classification returned by `asset-service`. */
export const AssetType = {
  NATIVE: "NATIVE",
  TOKEN: "TOKEN",
} as const;
export type AssetType = (typeof AssetType)[keyof typeof AssetType];

/** Platform availability status returned by `asset-service`. */
export const AssetStatus = {
  ACTIVE: "ACTIVE",
  DISABLED: "DISABLED",
  DEPRECATED: "DEPRECATED",
} as const;
export type AssetStatus = (typeof AssetStatus)[keyof typeof AssetStatus];

/**
 * Exact monetary representation returned by REST API endpoints (`billing-service`).
 * Atomic and formatted quantities are strings to avoid IEEE-754 precision loss.
 */
export interface Money {
  currency: string;
  decimals: number;
  atomic: string;
  formatted: string;
  display: string;
}

/** Compact monetary representation emitted inside webhook event payloads (`webhook-service`). */
export interface WebhookMoney {
  atomic: string;
  decimals: number;
  formatted?: string | null;
}

/** Cryptocurrency address with optional blockchain explorer link. */
export interface CryptoAddress {
  address: string;
  explorerUrl?: string | null;
}

/** Blockchain transaction hash with optional explorer link. */
export interface CryptoTransactionHash {
  hash: string;
  explorerUrl?: string | null;
}

/** Exchange rate snapshot applied to an invoice. */
export interface ExchangeRate {
  rate: string;
  fromCurrency: string;
  toCurrency: string;
}

/** Public store branding metadata attached to checkout responses. */
export interface StoreBranding {
  id: string;
  displayName: string;
  logoUrl?: string | null;
}

/** Confirmation progress for an invoice payment. */
export interface ConfirmationDetails {
  required: number;
  received: number;
}

/** Breakdown of pricing, payable, paid, and remaining amounts on an invoice. */
export interface InvoiceAmounts {
  pricing?: Money | null;
  payable?: Money | null;
  paid?: Money | null;
  due?: Money | null;
}

/** Minimal payment intent reference embedded inside an invoice. */
export interface InvoicePaymentIntent {
  id: string;
  externalId?: string | null;
  redirectUrl?: string | null;
}

/** On-chain deposit transaction recorded against an invoice. */
export interface InvoiceTransaction {
  transactionId?: CryptoTransactionHash | null;
  blockNumber: number;
  amount?: Money | null;
  fromAddress?: CryptoAddress | null;
  createdAt?: string | null;
}

/** Public invoice resource (`InvoiceDto`). */
export interface Invoice {
  id: string;
  storeId: string;
  paymentIntent?: InvoicePaymentIntent | null;
  address?: CryptoAddress | null;
  amounts?: InvoiceAmounts | null;
  exchangeRate?: ExchangeRate | null;
  status: InvoiceStatus;
  additionalStatus?: InvoiceAdditionalStatus | null;
  assetId: AssetId;
  networkId: NetworkId;
  createdAt?: string | null;
  expiresAt?: string | null;
  transactions: InvoiceTransaction[];
  confirmations?: ConfirmationDetails | null;
  checkoutUrl: string;
  store?: StoreBranding | null;
}

/** Request payload for `POST /v1/invoices` (`CreateInvoiceDto`). */
export interface CreateInvoiceInput {
  /** Payment amount in base currency as a decimal string (e.g. `"100.50"`). */
  pricingAmount: string;
  /** Pricing currency (`USD`, `EUR`, `USDT`, etc.). */
  pricingCurrency: PricingCurrency;
  /** Cryptocurrency accepted for payment. */
  assetId: AssetId;
  /** Blockchain network for settlement. */
  networkId: NetworkId;
  /** URL to redirect the customer after payment succeeds. */
  redirectUrl?: string | null;
  /** Merchant order reference identifier. */
  externalId?: string | null;
}

/** Realtime Server-Sent Event payload streamed by `GET /v1/invoices/{id}/events`. */
export interface InvoiceRealtimeEvent {
  invoiceId: string;
  status: InvoiceStatus;
  additionalStatus?: InvoiceAdditionalStatus | null;
  paidAmount?: Money | null;
  remainingAmount?: Money | null;
  timestamp?: string | null;
}

/** Public payment intent resource (`PaymentIntentDto`). */
export interface PaymentIntent {
  id: string;
  storeId: string;
  externalId?: string | null;
  pricingAmount?: Money | null;
  pricingCurrency: PricingCurrency;
  redirectUrl?: string | null;
  createdAt?: string | null;
  expiresAt?: string | null;
  status: PaymentIntentStatus;
  checkoutUrl: string;
  paymentTitle?: string | null;
  description?: string | null;
  store?: StoreBranding | null;
}

/** Request payload for `POST /v1/payment-intents` (`CreatePaymentIntentDto`). */
export interface CreatePaymentIntentInput {
  /** Pricing currency (`USD`, `EUR`, `USDT`, etc.). */
  pricingCurrency: PricingCurrency;
  /** Amount in base currency as a decimal string (e.g. `"100.50"`). */
  pricingAmount: string;
  /** Merchant order reference identifier. */
  externalId?: string | null;
  /** URL to redirect the customer after payment succeeds. */
  redirectUrl?: string | null;
  /** Custom checkout display title. */
  paymentTitle?: string | null;
  /** Optional payment description shown to customer. */
  description?: string | null;
}

/** Request payload for `POST /v1/payment-intents/{id}/invoices`. */
export interface CreateInvoiceForPaymentInput {
  assetId: AssetId;
  networkId: NetworkId;
}

/** Supported platform asset (`AssetDto`). */
export interface Asset {
  id: AssetId;
  symbol: string;
  name: string;
  type: AssetType;
  status: AssetStatus;
  logo: string;
}

/** Response shape containing active platform assets. */
export interface ListAssetsResponse {
  assets: Asset[];
}

/** Store-enabled payment method pair (`StoreAssetDto`). */
export interface StoreAsset {
  assetId: AssetId;
  networkId: NetworkId;
}

/** Response shape containing enabled store asset pairs. */
export interface ListStoreAssetsResponse {
  storeAssets: StoreAsset[];
}

/** Supported webhook event type strings emitted by `webhook-service`. */
export type WebhookEventType =
  | "invoice.created"
  | "invoice.payment_detected"
  | "invoice.confirmation_started"
  | "invoice.paid"
  | "invoice.expired";

export interface InvoiceCreatedWebhookData {
  invoiceId: string;
  storeId: string;
  address: string;
  payableAmount: WebhookMoney;
  paymentAssetId: string;
  expiresAt: string;
}

export interface InvoicePaymentDetectedWebhookData {
  invoiceId: string;
  storeId: string;
  paidAmount: WebhookMoney;
  remainingAmount: WebhookMoney;
  status: InvoiceStatus;
  additionalStatus?: InvoiceAdditionalStatus | null;
}

export interface InvoiceConfirmationStartedWebhookData {
  invoiceId: string;
  storeId: string;
}

export interface InvoicePaidWebhookData {
  invoiceId: string;
  storeId: string;
  paidAmount: WebhookMoney;
  status: InvoiceStatus;
  additionalStatus?: InvoiceAdditionalStatus | null;
}

export interface InvoiceExpiredWebhookData {
  invoiceId: string;
  storeId: string;
}

export interface InvoiceCreatedWebhookEvent {
  type: "invoice.created";
  data: InvoiceCreatedWebhookData;
}

export interface InvoicePaymentDetectedWebhookEvent {
  type: "invoice.payment_detected";
  data: InvoicePaymentDetectedWebhookData;
}

export interface InvoiceConfirmationStartedWebhookEvent {
  type: "invoice.confirmation_started";
  data: InvoiceConfirmationStartedWebhookData;
}

export interface InvoicePaidWebhookEvent {
  type: "invoice.paid";
  data: InvoicePaidWebhookData;
}

export interface InvoiceExpiredWebhookEvent {
  type: "invoice.expired";
  data: InvoiceExpiredWebhookData;
}

/** Discriminated union of all signed JamsrPay webhook events. */
export type WebhookEvent =
  | InvoiceCreatedWebhookEvent
  | InvoicePaymentDetectedWebhookEvent
  | InvoiceConfirmationStartedWebhookEvent
  | InvoicePaidWebhookEvent
  | InvoiceExpiredWebhookEvent;
