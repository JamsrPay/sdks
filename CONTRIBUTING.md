# Contributing to JamsrPay SDKs

## Architecture Principles

1. **Contract-first**: All public endpoints and schemas originate from [`specs/public.openapi.json`](specs/public.openapi.json) and [`specs/webhook-events.schema.json`](specs/webhook-events.schema.json).
2. **Cross-SDK conformance**: Every language SDK must pass all test vectors in [`fixtures/`](fixtures/webhook-signatures.json):
   - [`fixtures/webhook-signatures.json`](fixtures/webhook-signatures.json)
   - [`fixtures/problem-details.json`](fixtures/problem-details.json)
   - [`fixtures/money-serialization.json`](fixtures/money-serialization.json)
3. **Zero-dependency core**: Keep HTTP, SSE, and HMAC verification based on platform/stdlib primitives wherever practical (`fetch` + Web Crypto, Python stdlib, Go stdlib, PHP cURL/hash, Ruby Net::HTTP/OpenSSL, .NET BCL, JDK `java.net.http`).

## Spec Sync Workflow

When backend public REST contracts update in `docs-service`:

```bash
./scripts/sync-spec.sh
```

Update any affected types across `packages/*`, then run the full polyglot suite:

```bash
./scripts/test-all.sh
```
