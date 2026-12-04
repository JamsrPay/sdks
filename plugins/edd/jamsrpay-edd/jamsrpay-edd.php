<?php
/**
 * Plugin Name: JamsrPay Crypto Payments for Easy Digital Downloads
 * Plugin URI: https://jamsrpay.cloud
 * Description: Accept cryptocurrency payments in Easy Digital Downloads via JamsrPay hosted checkout and HMAC-SHA256 verified webhooks.
 * Version: 0.1.0
 * Requires at least: 6.2
 * Requires PHP: 8.1
 * Author: JamsrPay
 * Author URI: https://jamsrpay.cloud
 * License: MIT
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/gateway.php';

if (function_exists('add_filter') && function_exists('add_action')) {
    add_filter('edd_payment_gateways', ['JamsrPay_EDD_Gateway', 'register_gateway']);
    add_filter('edd_settings_sections_gateways', ['JamsrPay_EDD_Gateway', 'register_settings_section']);
    add_filter('edd_settings_gateways', ['JamsrPay_EDD_Gateway', 'register_settings']);
    add_action('edd_jamsrpay_cc_form', '__return_false');
    add_action('edd_gateway_jamsrpay', ['JamsrPay_EDD_Gateway', 'process_checkout']);
    add_action('init', ['JamsrPay_EDD_Gateway', 'listen_for_webhook']);
}
