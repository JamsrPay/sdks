#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(cd "${SCRIPT_DIR}/.." && pwd)"

echo "=== [1/4] PHP Plugin Lint & XML Validation ==="
find "${ROOT_DIR}/plugins" -name '*.php' -print0 | xargs -0 -n1 php -l >/dev/null
python3 - <<PY
import glob, xml.etree.ElementTree as ET
for f in glob.glob("${ROOT_DIR}/plugins/**/*.xml", recursive=True):
    ET.parse(f)
print("XML validation OK")
PY

echo "=== [2/4] PHP Plugin Test Suites (14 suites) ==="
php "${ROOT_DIR}/plugins/_shared/php/tests/GatewayHelperTest.php"
php "${ROOT_DIR}/plugins/woocommerce/tests/WooCommercePluginTest.php"
php "${ROOT_DIR}/plugins/edd/tests/EddPluginTest.php"
php "${ROOT_DIR}/plugins/whmcs/tests/WhmcsPluginTest.php"
php "${ROOT_DIR}/plugins/paymenter/tests/PaymenterPluginTest.php"
php "${ROOT_DIR}/plugins/fossbilling/tests/FossBillingPluginTest.php"
php "${ROOT_DIR}/plugins/blesta/tests/BlestaPluginTest.php"
php "${ROOT_DIR}/plugins/namelessmc/tests/NamelessMcPluginTest.php"
php "${ROOT_DIR}/plugins/prestashop/tests/PrestaShopPluginTest.php"
php "${ROOT_DIR}/plugins/opencart/tests/OpenCartPluginTest.php"
php "${ROOT_DIR}/plugins/magento/tests/MagentoPluginTest.php"
php "${ROOT_DIR}/plugins/shopware/tests/ShopwarePluginTest.php"
php "${ROOT_DIR}/plugins/xenforo/tests/XenForoPluginTest.php"
php "${ROOT_DIR}/plugins/bagisto/tests/BagistoPluginTest.php"

echo "=== [3/4] Node / TypeScript Plugins (Medusa & Shopify) ==="
for plugin_dir in medusa shopify; do
  (
    cd "${ROOT_DIR}/plugins/${plugin_dir}"
    if [[ ! -d node_modules ]]; then
      npm install --no-audit --no-fund --no-package-lock
    fi
    npm run typecheck
    npm run build
    bun test
  )
done

echo "=== [4/4] Python Plugin (Odoo) & Standalone ZIP Build ==="
PYTHONPATH="${ROOT_DIR}/packages/python/src:${ROOT_DIR}/plugins/odoo" \
  python3 -m unittest discover -s "${ROOT_DIR}/plugins/odoo/tests" -v

"${ROOT_DIR}/scripts/build-plugins.sh"

echo ""
echo "ALL 16 PLUGIN SUITES & STANDALONE ZIP BUILDS PASSED!"
