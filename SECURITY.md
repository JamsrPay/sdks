# Security Policy

## Reporting a Vulnerability

If you discover a security vulnerability in any JamsrPay SDK (for example, signature verification bypasses, timing leaks, credential handling bugs, or serialization issues), please **do not** open a public GitHub issue.

Report it responsibly to **security@jamsrpay.cloud** with:

- Affected SDK package name and version
- Reproduction steps or proof-of-concept
- Potential impact assessment

## Cryptographic & Precision Guarantees

All JamsrPay SDKs enforce:

- **Constant-time HMAC-SHA256 verification** on raw unparsed HTTP body bytes (`{timestamp}.{raw_body}`) with replay-window protection (`300s` default).
- **Prefix environment isolation** rejecting mismatched `apisec_live_*` / `apisec_test_*` keys against explicit environments.
- **Exact decimal & atomic string preservation** for monetary amounts (`Money` and `WebhookMoney`).
