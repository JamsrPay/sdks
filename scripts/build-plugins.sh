#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(cd "${SCRIPT_DIR}/.." && pwd)"
OUT_DIR="${ROOT_DIR}/dist-plugins"
STAGE_DIR="$(mktemp -d)"
trap 'rm -rf "${STAGE_DIR}"' EXIT

rm -rf "${OUT_DIR}"
mkdir -p "${OUT_DIR}"

bundle_php_deps() {
  local target_dir="$1"
  mkdir -p "${target_dir}/vendor/jamsrpay/jamsrpay-php" "${target_dir}/vendor/jamsrpay/plugin-core"
  cp -R "${ROOT_DIR}/packages/php/src" "${target_dir}/vendor/jamsrpay/jamsrpay-php/src"
  cp "${ROOT_DIR}/packages/php/composer.json" "${target_dir}/vendor/jamsrpay/jamsrpay-php/"
  cp "${ROOT_DIR}/LICENSE" "${target_dir}/vendor/jamsrpay/jamsrpay-php/"
  cp -R "${ROOT_DIR}/plugins/_shared/php/src" "${target_dir}/vendor/jamsrpay/plugin-core/src"
}

zip_dir() {
  local stage_root="$1"
  local zip_name="$2"
  (cd "${stage_root}" && zip -qr "${OUT_DIR}/${zip_name}" .)
  echo "Built dist-plugins/${zip_name}"
}

# 1. WooCommerce (WordPress upload zip: jamsrpay-woocommerce/)
S="${STAGE_DIR}/woocommerce"
mkdir -p "${S}"
cp -R "${ROOT_DIR}/plugins/woocommerce/jamsrpay-woocommerce" "${S}/jamsrpay-woocommerce"
bundle_php_deps "${S}/jamsrpay-woocommerce"
zip_dir "${S}" "jamsrpay-woocommerce.zip"

# 2. Easy Digital Downloads (WordPress upload zip: jamsrpay-edd/)
S="${STAGE_DIR}/edd"
mkdir -p "${S}"
cp -R "${ROOT_DIR}/plugins/edd/jamsrpay-edd" "${S}/jamsrpay-edd"
bundle_php_deps "${S}/jamsrpay-edd"
zip_dir "${S}" "jamsrpay-edd.zip"

# 3. WHMCS (modules/gateways/...)
S="${STAGE_DIR}/whmcs"
mkdir -p "${S}"
cp -R "${ROOT_DIR}/plugins/whmcs/modules" "${S}/modules"
cp "${ROOT_DIR}/plugins/whmcs/whmcs.json" "${S}/modules/gateways/jamsrpay/"
bundle_php_deps "${S}/modules/gateways/jamsrpay"
zip_dir "${S}" "jamsrpay-whmcs.zip"

# 4. Paymenter (JamsrPay/)
S="${STAGE_DIR}/paymenter"
mkdir -p "${S}/JamsrPay"
cp -R "${ROOT_DIR}/plugins/paymenter/src" "${S}/JamsrPay/src"
cp -R "${ROOT_DIR}/plugins/paymenter/routes" "${S}/JamsrPay/routes"
cp "${ROOT_DIR}/plugins/paymenter/composer.json" "${S}/JamsrPay/"
bundle_php_deps "${S}/JamsrPay"
zip_dir "${S}" "jamsrpay-paymenter.zip"

# 5. FOSSBilling (JamsrPay/)
S="${STAGE_DIR}/fossbilling"
mkdir -p "${S}/JamsrPay"
cp "${ROOT_DIR}/plugins/fossbilling/JamsrPay.php" "${S}/JamsrPay/"
bundle_php_deps "${S}/JamsrPay"
zip_dir "${S}" "jamsrpay-fossbilling.zip"

# 6. Blesta (jamsrpay/)
S="${STAGE_DIR}/blesta"
mkdir -p "${S}"
cp -R "${ROOT_DIR}/plugins/blesta/jamsrpay" "${S}/jamsrpay"
bundle_php_deps "${S}/jamsrpay"
zip_dir "${S}" "jamsrpay-blesta.zip"

# 7. NamelessMC (JamsrPay/)
S="${STAGE_DIR}/namelessmc"
mkdir -p "${S}"
cp -R "${ROOT_DIR}/plugins/namelessmc/JamsrPay" "${S}/JamsrPay"
bundle_php_deps "${S}/JamsrPay"
zip_dir "${S}" "jamsrpay-namelessmc.zip"

# 8. PrestaShop (jamsrpay/)
S="${STAGE_DIR}/prestashop"
mkdir -p "${S}"
cp -R "${ROOT_DIR}/plugins/prestashop/jamsrpay" "${S}/jamsrpay"
bundle_php_deps "${S}/jamsrpay"
zip_dir "${S}" "jamsrpay-prestashop.zip"

# 9. OpenCart 4 (jamsrpay.ocmod.zip root contains admin/, catalog/, install.json, vendor/)
S="${STAGE_DIR}/opencart"
mkdir -p "${S}"
cp -R "${ROOT_DIR}/plugins/opencart/jamsrpay/." "${S}/"
bundle_php_deps "${S}"
zip_dir "${S}" "jamsrpay-opencart.ocmod.zip"

# 10. XenForo 2 (upload/src/addons/JamsrPay/Gateway/)
S="${STAGE_DIR}/xenforo"
mkdir -p "${S}"
cp -R "${ROOT_DIR}/plugins/xenforo/upload" "${S}/upload"
bundle_php_deps "${S}/upload/src/addons/JamsrPay/Gateway"
zip_dir "${S}" "jamsrpay-xenforo.zip"

# 11. Odoo 17/18 addon (payment_jamsrpay/)
S="${STAGE_DIR}/odoo"
mkdir -p "${S}"
cp -R "${ROOT_DIR}/plugins/odoo/payment_jamsrpay" "${S}/payment_jamsrpay"
zip_dir "${S}" "jamsrpay-odoo.zip"

# Verify standalone WooCommerce, WHMCS, and OpenCart ZIPs boot without monorepo packages/
VERIFY_DIR="${STAGE_DIR}/verify"
mkdir -p "${VERIFY_DIR}/wc" "${VERIFY_DIR}/whmcs" "${VERIFY_DIR}/oc"
unzip -q "${OUT_DIR}/jamsrpay-woocommerce.zip" -d "${VERIFY_DIR}/wc"
unzip -q "${OUT_DIR}/jamsrpay-whmcs.zip" -d "${VERIFY_DIR}/whmcs"
unzip -q "${OUT_DIR}/jamsrpay-opencart.ocmod.zip" -d "${VERIFY_DIR}/oc"

php -r 'require $argv[1]; assert(class_exists(\JamsrPay\JamsrPayClient::class)); assert(class_exists(\JamsrPayPluginCore\GatewayHelper::class)); echo "PASS: standalone WooCommerce ZIP bootstrap\n";' "${VERIFY_DIR}/wc/jamsrpay-woocommerce/includes/bootstrap.php"
php -r 'require $argv[1]; assert(class_exists(\JamsrPay\JamsrPayClient::class)); assert(class_exists(\JamsrPayPluginCore\GatewayHelper::class)); echo "PASS: standalone WHMCS ZIP bootstrap\n";' "${VERIFY_DIR}/whmcs/modules/gateways/jamsrpay/bootstrap.php"
php -r 'require $argv[1]; assert(class_exists(\JamsrPayPluginCore\SdkBootstrap::class)); echo "PASS: standalone OpenCart ZIP layout\n";' "${VERIFY_DIR}/oc/vendor/jamsrpay/plugin-core/src/SdkBootstrap.php"
