# JamsrPay Official SDKs

Polyglot SDKs, pinned API specifications, and shared conformance test fixtures for the **JamsrPay** cryptocurrency payment gateway.

## Scoped Public API Surface

The JamsrPay SDKs cover merchant checkout, invoice creation, payment intents, realtime payment updates, supported asset discovery, and local webhook verification:

| Resource | Endpoints | Auth |
| --- | --- | --- |
| **Invoices** | `POST /v1/invoices`, `GET /v1/invoices/{id}`, `GET /v1/invoices/{id}/events` (SSE) | `x-api-key` for `POST /v1/invoices`; public read/stream by UUID |
| **Payment Intents** | `POST /v1/payment-intents`, `GET /v1/payment-intents/{id}`, `POST /v1/payment-intents/{id}/invoices` | `x-api-key` for `POST /v1/payment-intents`; public read & invoice selection by UUID |
| **Assets** | `GET /v1/assets`, `GET /v1/assets/{id}` | Public (no API key required) |
| **Store Assets** | `GET /v1/store-assets?store_id={id}`, `GET /v1/store-assets/{store_id}` | Public (no API key required) |
| **Webhooks** | Local `Webhook-Signature` (`HMAC-SHA256`) verification & typed `invoice.*` event parsing | Webhook signing secret (`whsec_live_*` / `whsec_test_*`) |

## Packages & Languages

Every SDK shares the pinned OpenAPI contract (`specs/`), validates against all conformance vectors (`fixtures/`), enforces API-key prefix environment resolution, sends/retries idempotent requests safely, normalizes RFC 7807 `ProblemDetails` & `ApiErrorPayload`, streams SSE updates, and verifies webhook signatures in constant time:

| Package | Directory | Target Ecosystem | Package Identifier |
| --- | --- | --- | --- |
| **TypeScript / JS** | [`packages/typescript`](packages/typescript) | Node.js >= 20, Bun, Deno, Edge | `@jamsrpay/sdk` |
| **Python** | [`packages/python`](packages/python) | Python >= 3.10 (Sync + Async) | `jamsrpay` |
| **PHP** | [`packages/php`](packages/php) | PHP >= 8.1 / Composer | `jamsrpay/jamsrpay-php` |
| **Go** | [`packages/go`](packages/go) | Go >= 1.21 | `github.com/JamsrPay/jamsrpay-go` |
| **Ruby** | [`packages/ruby`](packages/ruby) | Ruby >= 2.6 | `jamsrpay` |
| **Rust** | [`packages/rust`](packages/rust) | Async Rust (`tokio` + `reqwest`) | `jamsrpay` |
| **C# / .NET** | [`packages/dotnet`](packages/dotnet) | .NET (`net10.0`) | `JamsrPay` |
| **Java / Kotlin JVM** | [`packages/java`](packages/java) | Java >= 17 & Kotlin JVM | `io.github.jamsrpay:jamsrpay-java` |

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
│   ├── sync-spec.sh                 # Syncs & validates specs/public.openapi.json from docs-service
│   ├── test-all.sh                  # Runs conformance & unit tests across all 8 SDK packages
│   ├── test-plugins.sh              # Runs test suites across all 16 commerce/billing plugins
│   └── build-plugins.sh             # Builds standalone upload-ready plugin ZIPs into dist-plugins/
├── plugins/                         # Turnkey e-commerce, billing & ERP plugins (WooCommerce, WHMCS, Medusa, Shopify, Odoo, etc.)
└── packages/
    ├── typescript/
    ├── python/
    ├── php/
    ├── go/
    ├── ruby/
    ├── rust/
    ├── dotnet/
    └── java/
```

## Environments

- **Production** (`apisec_live_*`): `https://api.jamsrpay.cloud`
- **Sandbox** (`apisec_test_*`): `https://api-sandbox.jamsrpay.cloud`

API keys are automatically inspected by prefix (`apisec_live_*` / `apisec_test_*`) to select the environment unless explicitly overridden via `environment` or `baseUrl`.

## Spec Sync, Distribution & Verification

See [`DISTRIBUTION.md`](DISTRIBUTION.md) for registry coordinates, tag patterns (`ts/v*`, `py/v*`, `go/v*`, etc.), and automated Go/PHP mirror repository syncing.

```bash
./scripts/sync-spec.sh
./scripts/test-all.sh
```
