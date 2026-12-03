#!/usr/bin/env bash
set -euo pipefail

# Prepares standalone distribution trees for Go (`jamsrpay-go`) and PHP (`jamsrpay-php`),
# bundling specs/ and fixtures/ inside test-only folders so `go test` and `php tests/run.php`
# pass identically in split mirror repositories.

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(cd "${SCRIPT_DIR}/.." && pwd)"

TARGET="${1:-all}"
OUT_BASE="${2:-/tmp/jamsrpay-mirrors}"

prepare_go() {
  local dest="${OUT_BASE}/jamsrpay-go"
  rm -rf "${dest}"
  mkdir -p "${dest}/testdata/conformance/specs" "${dest}/testdata/conformance/fixtures"

  rsync -a \
    --exclude='.git' \
    "${ROOT_DIR}/packages/go/" "${dest}/"

  cp "${ROOT_DIR}/specs/public.openapi.json" "${dest}/testdata/conformance/specs/"
  cp "${ROOT_DIR}/specs/webhook-events.schema.json" "${dest}/testdata/conformance/specs/"
  cp "${ROOT_DIR}/fixtures/"*.json "${dest}/testdata/conformance/fixtures/"
  cp "${ROOT_DIR}/LICENSE" "${dest}/LICENSE"

  echo "Prepared Go mirror tree at ${dest}"
}

prepare_php() {
  local dest="${OUT_BASE}/jamsrpay-php"
  rm -rf "${dest}"
  mkdir -p "${dest}/tests/conformance/specs" "${dest}/tests/conformance/fixtures"

  rsync -a \
    --exclude='.git' \
    --exclude='vendor' \
    "${ROOT_DIR}/packages/php/" "${dest}/"

  cp "${ROOT_DIR}/specs/public.openapi.json" "${dest}/tests/conformance/specs/"
  cp "${ROOT_DIR}/specs/webhook-events.schema.json" "${dest}/tests/conformance/specs/"
  cp "${ROOT_DIR}/fixtures/"*.json "${dest}/tests/conformance/fixtures/"
  cp "${ROOT_DIR}/LICENSE" "${dest}/LICENSE"

  echo "Prepared PHP mirror tree at ${dest}"
}

case "${TARGET}" in
  go)
    prepare_go
    ;;
  php)
    prepare_php
    ;;
  all)
    prepare_go
    prepare_php
    ;;
  *)
    echo "Usage: $0 [go|php|all] [output_dir]" >&2
    exit 1
    ;;
esac
