# JamsrPay Official SDKs

Polyglot SDKs, pinned API specifications, and shared conformance test fixtures for the **JamsrPay** cryptocurrency payment gateway.

## Scoped Public API Surface

The JamsrPay SDKs focus on merchant checkout, invoice creation, payment intents, realtime payment updates, supported asset discovery, and webhook verification:

| Resource | Endpoints | Auth |
| --- | --- | --- |
| **Invoices** | `POST /v1/invoices`, `GET /v1/invoices/{id}`, `GET /v1/invoices/{id}/events` (SSE) | `x-api-key` for `POST /v1/invoices`; public read/stream by UUID |
| **Payment Intents** | `POST /v1/payment-intents`, `GET /v1/payment-intents/{id}`, `POST /v1/payment-intents/{id}/invoices` | `x-api-key` for `POST /v1/payment-intents`; public read & invoice selection by UUID |
| **Assets** | `GET /v1/assets`, `GET /v1/assets/{id}` | Public (no API key required) |
| **Store Assets** | `GET /v1/store-assets?store_id={id}`, `GET /v1/store-assets/{store_id}` | Public (no API key required) |
| **Webhooks** | Local `Webhook-Signature` (`HMAC-SHA256`) verification & typed `invoice.*` event parsing | Webhook signing secret (`whsec_live_*` / `whsec_test_*`) |

## Repository Layout

```
sdks/
├── specs/
│   ├── public.openapi.json          # Pinned OpenAPI 3.1 contract exported from docs-service
│   └── webhook-events.schema.json   # Webhook payload & signature contract schema
├── fixtures/
│   ├── webhook-signatures.json      # Cross-SDK HMAC-SHA256 test vectors
│   ├── problem-details.json         # RFC 7807 ProblemDetails & ApiErrorPayload normalization fixtures
│   └── money-serialization.json     # Arbitrary-precision decimal & atomic Money fixtures
├── scripts/
│   └── sync-spec.sh                 # Syncs & validates specs/public.openapi.json from docs-service
└── packages/
    └── typescript/                  # @jamsrpay/sdk (Reference implementation)
```

Planned next packages sharing the same `specs/` and `fixtures/`:
- `packages/python/` (`jamsrpay`)
- `packages/php/` (`jamsrpay/jamsrpay-php`)
- `packages/go/` (`github.com/jamsrpay/jamsrpay-go`)

## Environments

- **Production** (`apisec_live_*`): `https://api.jamsrpay.cloud`
- **Sandbox** (`apisec_test_*`): `https://api-sandbox.jamsrpay.cloud`

API keys are automatically inspected by prefix (`apisec_live_*` / `apisec_test_*`) to select the environment unless explicitly overridden via `environment` or `baseUrl`.

## Spec Sync

With the local stack running (`docs-service` on `http://localhost:8009`):

```bash
./scripts/sync-spec.sh
```
