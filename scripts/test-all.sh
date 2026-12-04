#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(cd "${SCRIPT_DIR}/.." && pwd)"

echo "=== [1/8] TypeScript SDK (@jamsrpay/sdk) ==="
(
  cd "${ROOT_DIR}/packages/typescript"
  rm -rf dist
  bun run typecheck
  bun run build
  bun test
)

echo "=== [2/8] Python SDK (jamsrpay) ==="
(
  cd "${ROOT_DIR}/packages/python"
  PYTHONPATH=src python3 -m unittest discover -s tests -t . -v
)

echo "=== [3/8] Go SDK (github.com/JamsrPay/jamsrpay-go) ==="
(
  cd "${ROOT_DIR}/packages/go"
  go vet ./...
  go test -race -v ./...
)

echo "=== [4/8] PHP SDK (jamsrpay/jamsrpay-php) ==="
(
  cd "${ROOT_DIR}/packages/php"
  find src tests -name '*.php' -print0 | xargs -0 -n1 php -l >/dev/null
  php tests/run.php
)

echo "=== [5/8] Ruby SDK (jamsrpay) ==="
(
  cd "${ROOT_DIR}/packages/ruby"
  find lib test -name '*.rb' -print0 | xargs -0 -n1 ruby -c >/dev/null
  ruby -Ilib -Itest test/run_all.rb
)

echo "=== [6/8] Rust SDK (jamsrpay) ==="
(
  cd "${ROOT_DIR}/packages/rust"
  env -u HTTP_PROXY -u HTTPS_PROXY -u http_proxy -u https_proxy \
    RUSTC_WRAPPER="" \
    CARGO_TARGET_DIR="${CARGO_TARGET_DIR:-/tmp/jamsrpay-rust-sdk}" \
    cargo test --offline
)

echo "=== [7/8] C# / .NET SDK (JamsrPay) ==="
(
  cd "${ROOT_DIR}/packages/dotnet"
  dotnet build JamsrPay.sln --verbosity quiet
  dotnet run --project tests/JamsrPay.Tests --no-build
)

echo "=== [8/8] Java / Kotlin JVM SDK (io.github.jamsrpay:jamsrpay-java) ==="
(
  JAVA_OUT="/tmp/jamsrpay-java-classes"
  rm -rf "${JAVA_OUT}"
  mkdir -p "${JAVA_OUT}"
  cd "${ROOT_DIR}/packages/java"
  javac --release 17 -Xlint:all -Werror -d "${JAVA_OUT}" $(find src -name '*.java')
  java -cp "${JAVA_OUT}" com.jamsrpay.ConformanceAndClientTest
)

echo ""
echo "ALL 8 SDK TEST SUITES PASSED!"
