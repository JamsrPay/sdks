export interface ShopifyPaymentSessionRequest {
  id: string;
  gid: string;
  group?: string;
  amount: string;
  currency: string;
  test: boolean;
  kind?: "sale" | "authorization";
  proposed_at?: string;
  payment_method?: {
    type?: string;
    data?: {
      cancel_url?: string;
    };
  };
  cancel_url?: string;
}

export interface ShopInstallation {
  shopDomain: string;
  shopifyAccessToken: string;
  jamsrpayLiveApiKey?: string;
  jamsrpayTestApiKey?: string;
  jamsrpayWebhookSecret: string;
  jamsrpayBaseUrl?: string;
}

export type SessionLifecycleStatus = "open" | "pending" | "resolved" | "rejected";

export interface StoredPaymentSession {
  sessionId: string;
  gid: string;
  shopDomain: string;
  amount: string;
  currency: string;
  test: boolean;
  cancelUrl: string;
  jamsrpayPaymentIntentId: string;
  jamsrpayCheckoutUrl: string;
  jamsrpayInvoiceId?: string;
  status: SessionLifecycleStatus;
  createdAt: string;
  updatedAt: string;
}

export interface ShopifyPaymentsConfig {
  port: number;
  shopifyApiSecret: string;
  shopifyApiVersion: string;
  defaultRedirectUrl: string;
  jamsrpayDefaultLiveApiKey?: string;
  jamsrpayDefaultTestApiKey?: string;
  jamsrpayDefaultWebhookSecret?: string;
  jamsrpayBaseUrl?: string;
  mtlsCertPem?: string;
  mtlsKeyPem?: string;
  mtlsCaPem?: string;
  storagePath?: string;
}
