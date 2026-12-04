<?php

declare(strict_types=1);

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

final class WC_Gateway_JamsrPay_Blocks_Support extends AbstractPaymentMethodType
{
    protected $name = 'jamsrpay';

    /** @var array<string, mixed> */
    protected $settings = [];

    public function initialize(): void
    {
        $this->settings = function_exists('get_option') ? (array) get_option('woocommerce_jamsrpay_settings', []) : [];
    }

    public function is_active(): bool
    {
        return ($this->settings['enabled'] ?? 'no') === 'yes'
            && trim((string) ($this->settings['api_key'] ?? '')) !== ''
            && trim((string) ($this->settings['webhook_secret'] ?? '')) !== '';
    }

    public function get_payment_method_script_handles(): array
    {
        if (!function_exists('wp_register_script') || !function_exists('plugins_url')) {
            return [];
        }

        wp_register_script(
            'jamsrpay-wc-blocks',
            plugins_url('assets/js/blocks.js', JAMSRPAY_WC_PLUGIN_FILE),
            ['wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities'],
            JAMSRPAY_WC_VERSION,
            true
        );

        return ['jamsrpay-wc-blocks'];
    }

    /**
     * @return array<string, mixed>
     */
    public function get_payment_method_data(): array
    {
        return [
            'title' => (string) ($this->settings['title'] ?? 'Pay with Crypto (JamsrPay)'),
            'description' => (string) ($this->settings['description'] ?? 'Pay securely using cryptocurrency via JamsrPay.'),
            'supports' => ['products'],
        ];
    }
}
