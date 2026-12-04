import https from "node:https";

export interface ShopifyAdminOptions {
  apiVersion: string;
  mtlsCertPem?: string;
  mtlsKeyPem?: string;
  mtlsCaPem?: string;
  graphqlTransport?: (url: string, headers: Record<string, string>, body: string) => Promise<{ status: number; body: string }>;
}

export interface ShopifyUserError {
  field?: string[];
  message: string;
}

export interface ShopifyAdminClient {
  paymentsAppConfigure(shopDomain: string, accessToken: string, externalHandle: string, ready: boolean): Promise<void>;
  paymentSessionResolve(shopDomain: string, accessToken: string, gid: string): Promise<void>;
  paymentSessionPending(
    shopDomain: string,
    accessToken: string,
    gid: string,
    pendingExpiresAtIso: string,
    reason?: "PARTNER_ACTION_REQUIRED" | "BUYER_ACTION_REQUIRED",
  ): Promise<void>;
  paymentSessionReject(
    shopDomain: string,
    accessToken: string,
    gid: string,
    code: string,
    merchantMessage: string,
  ): Promise<void>;
}

export function createShopifyAdminClient(options: ShopifyAdminOptions): ShopifyAdminClient {
  const agent =
    options.mtlsCertPem && options.mtlsKeyPem
      ? new https.Agent({
          cert: options.mtlsCertPem,
          key: options.mtlsKeyPem,
          ca: options.mtlsCaPem,
        })
      : undefined;

  async function postGraphql(shopDomain: string, accessToken: string, query: string, variables: Record<string, unknown>): Promise<Record<string, unknown>> {
    const cleanShop = shopDomain.trim().replace(/^https?:\/\//, "").replace(/\/+$/, "");
    const url = `https://${cleanShop}/payments_apps/api/${options.apiVersion}/graphql.json`;
    const body = JSON.stringify({ query, variables });
    const headers = {
      "Content-Type": "application/json",
      "X-Shopify-Access-Token": accessToken,
    };

    let status: number;
    let rawResp: string;

    if (options.graphqlTransport) {
      const res = await options.graphqlTransport(url, headers, body);
      status = res.status;
      rawResp = res.body;
    } else if (agent) {
      const res = await new Promise<{ status: number; body: string }>((resolve, reject) => {
        const req = https.request(url, { method: "POST", headers, agent }, (resp) => {
          const chunks: Buffer[] = [];
          resp.on("data", (c) => chunks.push(Buffer.isBuffer(c) ? c : Buffer.from(c)));
          resp.on("end", () => resolve({ status: resp.statusCode ?? 500, body: Buffer.concat(chunks).toString("utf8") }));
        });
        req.on("error", reject);
        req.write(body);
        req.end();
      });
      status = res.status;
      rawResp = res.body;
    } else {
      const resp = await fetch(url, { method: "POST", headers, body });
      status = resp.status;
      rawResp = await resp.text();
    }

    if (status < 200 || status >= 300) {
      throw new Error(`Shopify GraphQL HTTP ${status}: ${rawResp}`);
    }

    const json = JSON.parse(rawResp) as { data?: Record<string, unknown>; errors?: Array<{ message: string }> };
    if (json.errors?.length) {
      throw new Error(`Shopify GraphQL errors: ${json.errors.map((e) => e.message).join("; ")}`);
    }
    return json.data ?? {};
  }

  function assertNoUserErrors(data: Record<string, unknown>, mutationKey: string): void {
    const result = data[mutationKey] as { userErrors?: ShopifyUserError[] } | undefined;
    if (result?.userErrors?.length) {
      throw new Error(`Shopify ${mutationKey} failed: ${result.userErrors.map((e) => e.message).join("; ")}`);
    }
  }

  return {
    async paymentsAppConfigure(shopDomain, accessToken, externalHandle, ready) {
      const data = await postGraphql(
        shopDomain,
        accessToken,
        `mutation paymentsAppConfigure($externalHandle: String, $ready: Boolean!) {
          paymentsAppConfigure(externalHandle: $externalHandle, ready: $ready) {
            paymentsAppConfiguration { externalHandle ready }
            userErrors { field message }
          }
        }`,
        { externalHandle, ready },
      );
      assertNoUserErrors(data, "paymentsAppConfigure");
    },

    async paymentSessionResolve(shopDomain, accessToken, gid) {
      const data = await postGraphql(
        shopDomain,
        accessToken,
        `mutation paymentSessionResolve($id: ID!) {
          paymentSessionResolve(id: $id) {
            paymentSession { id state { ... on PaymentSessionStateResolved { code } } nextAction { action context { ... on PaymentSessionActionsRedirect { redirectUrl } } } }
            userErrors { field message }
          }
        }`,
        { id: gid },
      );
      assertNoUserErrors(data, "paymentSessionResolve");
    },

    async paymentSessionPending(shopDomain, accessToken, gid, pendingExpiresAtIso, reason = "PARTNER_ACTION_REQUIRED") {
      const data = await postGraphql(
        shopDomain,
        accessToken,
        `mutation paymentSessionPending($id: ID!, $pendingExpiresAt: DateTime!, $reason: PaymentSessionStatePendingReason!) {
          paymentSessionPending(id: $id, pendingExpiresAt: $pendingExpiresAt, reason: $reason) {
            paymentSession { id }
            userErrors { field message }
          }
        }`,
        { id: gid, pendingExpiresAt: pendingExpiresAtIso, reason },
      );
      assertNoUserErrors(data, "paymentSessionPending");
    },

    async paymentSessionReject(shopDomain, accessToken, gid, code, merchantMessage) {
      const data = await postGraphql(
        shopDomain,
        accessToken,
        `mutation paymentSessionReject($id: ID!, $reason: PaymentSessionRejectionReasonInput!) {
          paymentSessionReject(id: $id, reason: $reason) {
            paymentSession { id nextAction { action context { ... on PaymentSessionActionsRedirect { redirectUrl } } } }
            userErrors { field message }
          }
        }`,
        { id: gid, reason: { code, merchantMessage } },
      );
      assertNoUserErrors(data, "paymentSessionReject");
    },
  };
}
