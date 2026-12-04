# SDK Distribution & Release Strategy

This repository (`https://github.com/JamsrPay/sdks`) is the **single source of truth** for all JamsrPay SDK packages, API specifications, and conformance fixtures.

## Package Registries

| Language | Package Name | Registry | Release Tag Pattern |
| --- | --- | --- | --- |
| **TypeScript / JS** | `@jamsrpay/sdk` | npm | `ts/vX.Y.Z` |
| **Python** | `jamsrpay` | PyPI | `py/vX.Y.Z` |
| **Rust** | `jamsrpay` | crates.io | `rs/vX.Y.Z` |
| **Ruby** | `jamsrpay` | RubyGems | `rb/vX.Y.Z` |
| **C# / .NET** | `JamsrPay` | NuGet | `dotnet/vX.Y.Z` |
| **Java / Kotlin JVM** | `io.github.jamsrpay:jamsrpay-java` | Maven Central | `java/vX.Y.Z` |
| **Go** | `github.com/JamsrPay/jamsrpay-go` | pkg.go.dev (via mirror repo) | `go/vX.Y.Z` |
| **PHP** | `jamsrpay/jamsrpay-php` | Packagist (via mirror repo) | `php/vX.Y.Z` |

## Go & PHP Mirror Repository Strategy

Go modules (`go.mod` + `vX.Y.Z` SemVer tags) and Packagist Composer packages expect dedicated repository roots:

- `packages/go/` mirrors to **`https://github.com/JamsrPay/jamsrpay-go`**
- `packages/php/` mirrors to **`https://github.com/JamsrPay/jamsrpay-php`**

### Why Mirror Repos?

1. **Clean Go import path**: Users write `go get github.com/JamsrPay/jamsrpay-go@v0.1.0` instead of `github.com/JamsrPay/sdks/packages/go`.
2. **Clean Packagist root**: Packagist reads root `composer.json` (`jamsrpay/jamsrpay-php`) and auto-syncs `vX.Y.Z` tags cleanly.
3. **Standalone tests in mirrors**: [`.github/workflows/sync-mirrors.yml`](.github/workflows/sync-mirrors.yml) copies `specs/` and `fixtures/` into `testdata/` (Go) / `tests/conformance/` (PHP) on sync and publishes clean mirror commits/tags (while `.gitattributes` excludes test fixtures from downloaded production ZIP archives for PHP).

### One-Time Org Setup Checklist

1. Create public GitHub repositories `JamsrPay/jamsrpay-go` and `JamsrPay/jamsrpay-php`.
2. Add repository secret `SDK_MIRROR_TOKEN` (PAT or GitHub App token with `contents:write` on `jamsrpay-go` and `jamsrpay-php`).
3. Configure registry publishing credentials/OIDC:
   - npm Trusted Publishing (OIDC) for `@jamsrpay/sdk` (after initial `npm publish --access public`)
   - PyPI Trusted Publishers for `jamsrpay`
   - `CARGO_REGISTRY_TOKEN` for `jamsrpay`
   - RubyGems Trusted Publishing (OIDC + `RUBYGEMS_OWNER_ID` var for first release) or `RUBYGEMS_API_KEY` for `jamsrpay`
   - NuGet Trusted Publishing (OIDC + `NUGET_USERNAME` var) or `NUGET_API_KEY` for `JamsrPay`
   - Maven Central portal credentials (`MAVEN_USERNAME`, `MAVEN_PASSWORD`, `MAVEN_GPG_PRIVATE_KEY`, `MAVEN_GPG_PASSPHRASE`)
   - Link `JamsrPay/jamsrpay-php` on Packagist.org.
