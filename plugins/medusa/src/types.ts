export interface JamsrPayMedusaOptions {
  apiKey: string;
  webhookSecret: string;
  environment?: "production" | "sandbox";
  baseUrl?: string;
  redirectUrl?: string;
}

export type MedusaPaymentSessionStatus =
  | "authorized"
  | "captured"
  | "pending"
  | "requires_more"
  | "error"
  | "canceled";

export type MedusaWebhookAction =
  | "authorized"
  | "captured"
  | "pending"
  | "canceled"
  | "failed"
  | "requires_more"
  | "not_supported";

export interface InitiatePaymentInput {
  amount: string | number;
  currency_code: string;
  data?: Record<string, unknown>;
  context?: Record<string, unknown>;
}

export interface InitiatePaymentOutput {
  id: string;
  data: Record<string, unknown>;
}

export interface ProviderWebhookPayload {
  payload: {
    data: Record<string, unknown>;
    rawData: string | Buffer | Uint8Array;
    headers: Record<string, string | string[] | undefined>;
  };
}

export interface WebhookActionResult {
  action: MedusaWebhookAction;
  data?: {
    session_id: string;
    amount: string | number;
  };
}
