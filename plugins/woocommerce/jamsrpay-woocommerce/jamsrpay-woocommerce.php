<?php
/**
 * Plugin Name: JamsrPay Crypto Payments for WooCommerce
 * Plugin URI: https://jamsrpay.cloud
 * Description: Accept USDT, USDC, BTC, ETH, SOL, TRX, BNB, LTC, and POL payments in WooCommerce via JamsrPay hosted checkout and real-time HMAC-verified webhooks.
 * Version: 0.1.0
 * Requires at least: 6.2
 * Tested up to: 6.7
 * Requires PHP: 8.1
 * WC requires at least: 7.5
 * WC tested up to: 9.5
 * Author: JamsrPay
 * Author URI: https://jamsrpay.cloud
 * License: MIT
 * License URI: https://opensource.org/licenses/MIT
 * Text Domain: jamsrpay-woocommerce
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

define('JAMSRPAY_WC_VERSION', '0.1.0');
define('JAMSRPAY_WC_PLUGIN_FILE', __FILE__);
define('JAMSRPAY_WC_PLUGIN_DIR', __DIR__);

require_once __DIR__ . '/includes/bootstrap.php';

add_action('before_woocommerce_init', static function (): void {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);
    }
});

add_action('plugins_loaded', static function (): void {
    if (!class_exists('WC_Payment_Gateway')) {
        return;
    }

    require_once JAMSRPAY_WC_PLUGIN_DIR . '/includes/class-wc-gateway-jamsrpay.php';

    add_filter('woocommerce_payment_gateways', static function (array $gateways): array {
        $gateways[] = \WC_Gateway_JamsrPay::class;
        return $gateways;
    });
});

add_action('woocommerce_blocks_loaded', static function (): void {
    if (!class_exists(\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType::class)) {
        return;
    }

    require_once JAMSRPAY_WC_PLUGIN_DIR . '/includes/class-wc-jamsrpay-blocks.php';

    add_action(
        'woocommerce_blocks_payment_method_type_registration',
        static function ($paymentMethodRegistry): void {
            $paymentMethodRegistry->register(new \WC_Gateway_JamsrPay_Blocks_Support());
        }
    );
});
