<?php

declare(strict_types=1);

if (!defined('WHMCS')) {
    exit('This file cannot be accessed directly');
}

require_once __DIR__ . '/jamsrpay/bootstrap.php';

use JamsrPay\JamsrPayClient;
use JamsrPayPluginCore\GatewayHelper;

function jamsrpay_MetaData(): array
{
    return [
        'DisplayName' => 'JamsrPay Crypto Payments',
        'APIVersion' => '1.1',
        'DisableLocalCreditCardInput' => true,
        'TokenisedStorage' => false,
    ];
}

function jamsrpay_config(): array
{
    return [
        'FriendlyName' => [
            'Type' => 'System',
            'Value' => 'Pay with Crypto (JamsrPay)',
        ],
        'apiKey' => [
            'FriendlyName' => 'API Secret Key',
            'Type' => 'password',
            'Size' => '64',
            'Default' => '',
            'Description' => 'Enter your JamsrPay API secret key (apisec_live_* or apisec_test_*).',
        ],
        'webhookSecret' => [
            'FriendlyName' => 'Webhook Signing Secret',
            'Type' => 'password',
            'Size' => '64',
            'Default' => '',
            'Description' => 'Enter your whsec_live_* or whsec_test_* secret. Webhook URL: {systemurl}/modules/gateways/callback/jamsrpay.php',
        ],
        'environmentOverride' => [
            'FriendlyName' => 'Environment',
            'Type' => 'dropdown',
            'Options' => [
                'auto' => 'Auto-detect from API key prefix',
                'production' => 'Production (api.jamsrpay.cloud)',
                'sandbox' => 'Sandbox (api-sandbox.jamsrpay.cloud)',
            ],
            'Default' => 'auto',
        ],
        'customBaseUrl' => [
            'FriendlyName' => 'Custom API Base URL (Optional)',
            'Type' => 'text',
            'Size' => '64',
            'Default' => '',
            'Description' => 'Optional base URL override. Leave blank for standard JamsrPay cloud.',
        ],
    ];
}

function jamsrpay_make_client(array $gatewayParams, ?JamsrPayClient $override = null): JamsrPayClient
{
    if ($override !== null) {
        return $override;
    }
    $options = [];
    $env = trim((string) ($gatewayParams['environmentOverride'] ?? 'auto'));
    if ($env !== '' && $env !== 'auto') {
        $options['environment'] = $env;
    }
    $baseUrl = trim((string) ($gatewayParams['customBaseUrl'] ?? ''));
    if ($baseUrl !== '') {
        $options['base_url'] = $baseUrl;
    }
    return GatewayHelper::makeClient((string) ($gatewayParams['apiKey'] ?? ''), $options);
}

/**
 * Generates hosted checkout payment redirect HTML for WHMCS invoice views.
 */
function jamsrpay_link(array $params, ?JamsrPayClient $clientOverride = null): string
{
    $invoiceId = (string) ($params['invoiceid'] ?? '');
    $amount = (string) ($params['amount'] ?? '0');
    $currency = (string) ($params['currency'] ?? 'USD');
    $returnUrl = (string) ($params['returnurl'] ?? ($params['systemurl'] ?? ''));
    $companyName = trim((string) ($params['companyname'] ?? 'Merchant'));
    $label = htmlspecialchars((string) ($params['langpaynow'] ?? 'Pay Now with Crypto'), ENT_QUOTES, 'UTF-8');

    try {
        $client = jamsrpay_make_client($params, $clientOverride);
        $checkout = GatewayHelper::createCheckoutIntent($client, [
            'plugin_prefix' => 'whmcs',
            'order_id' => $invoiceId,
            'amount' => $amount,
            'currency' => $currency,
            'redirect_url' => $returnUrl,
            'title' => sprintf('%s - Invoice #%s', $companyName, $invoiceId),
            'description' => (string) ($params['description'] ?? ('WHMCS Invoice #' . $invoiceId)),
        ]);

        $safeUrl = htmlspecialchars($checkout['checkout_url'], ENT_QUOTES, 'UTF-8');
        return '<form method="get" action="' . $safeUrl . '">'
            . '<button type="submit" class="btn btn-primary">' . $label . '</button>'
            . '</form>';
    } catch (\Throwable $e) {
        $safeError = htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
        return '<div class="alert alert-danger">Unable to initialize JamsrPay checkout: ' . $safeError . '</div>';
    }
}
