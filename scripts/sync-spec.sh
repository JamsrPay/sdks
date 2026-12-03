#!/usr/bin/env bash
set -euo pipefail

DOCS_URL="${1:-http://localhost:8009}"
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(cd "${SCRIPT_DIR}/.." && pwd)"
OUT_PATH="${ROOT_DIR}/specs/public.openapi.json"
TMP_PATH="$(mktemp)"

cleanup() {
  rm -f "${TMP_PATH}"
}
trap cleanup EXIT

echo "Refreshing docs-service OpenAPI registry at ${DOCS_URL}..."
curl --noproxy '*' -fsSL -X POST "${DOCS_URL}/api/refresh" >/dev/null || true

echo "Fetching unified OpenAPI spec from ${DOCS_URL}/docs/openapi.json..."
curl --noproxy '*' -fsSL "${DOCS_URL}/docs/openapi.json" | python3 -m json.tool > "${TMP_PATH}"

python3 - "${TMP_PATH}" <<'PY'
import json
import sys

with open(sys.argv[1], "r", encoding="utf-8") as f:
    spec = json.load(f)

expected_paths = {
    "/v1/assets",
    "/v1/assets/{id}",
    "/v1/invoices",
    "/v1/invoices/{id}",
    "/v1/invoices/{id}/events",
    "/v1/payment-intents",
    "/v1/payment-intents/{id}",
    "/v1/payment-intents/{id}/invoices",
    "/v1/store-assets",
    "/v1/store-assets/{store_id}",
}
actual_paths = set(spec.get("paths", {}).keys())
missing_paths = sorted(expected_paths - actual_paths)
if missing_paths:
    raise SystemExit(f"Missing expected OpenAPI paths: {missing_paths}")

tags = [t.get("name") for t in spec.get("tags", [])]
if len(tags) != len(set(tags)):
    raise SystemExit(f"Duplicate OpenAPI tags detected: {tags}")

schemas = spec.get("components", {}).get("schemas", {})
enum_checks = {
    "InvoiceStatus": ["AWAITING_PAYMENT", "PAID", "CONFIRMING", "EXPIRED"],
    "InvoiceAdditionalStatus": ["OVERPAID", "PARTIALLY_PAID", "MARKED_PAID"],
    "PaymentIntentStatus": ["AWAITING_PAYMENT", "SUCCEEDED", "EXPIRED"],
    "AssetStatusDto": ["ACTIVE", "DISABLED", "DEPRECATED"],
    "AssetTypeDto": ["NATIVE", "TOKEN"],
}
for name, expected in enum_checks.items():
    actual = schemas.get(name, {}).get("enum")
    if actual != expected:
        raise SystemExit(f"Enum mismatch for {name}: expected {expected}, got {actual}")

network_enum = schemas.get("NetworkId", {}).get("enum", [])
if not network_enum or not all(v.isupper() and "_" in v for v in network_enum):
    raise SystemExit(f"NetworkId is not canonical SCREAMING_SNAKE_CASE: {network_enum}")

print(f"Validated OpenAPI spec: {len(actual_paths)} paths, {len(schemas)} schemas, {len(tags)} tags.")
PY

mv "${TMP_PATH}" "${OUT_PATH}"
echo "Updated ${OUT_PATH}"
