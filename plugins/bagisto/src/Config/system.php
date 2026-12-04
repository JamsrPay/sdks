<?php

return [
    [
        'key' => 'sales.payment_methods.jamsrpay',
        'name' => 'JamsrPay Crypto Payments',
        'sort' => 5,
        'fields' => [
            ['name' => 'title', 'title' => 'Title', 'type' => 'text', 'channel_based' => true, 'locale_based' => true],
            ['name' => 'description', 'title' => 'Description', 'type' => 'textarea', 'channel_based' => true, 'locale_based' => true],
            ['name' => 'api_key', 'title' => 'API Secret Key (apisec_live_* / apisec_test_*)', 'type' => 'password'],
            ['name' => 'webhook_secret', 'title' => 'Webhook Signing Secret (whsec_*)', 'type' => 'password'],
            ['name' => 'environment', 'title' => 'Environment (auto/production/sandbox)', 'type' => 'text'],
            ['name' => 'custom_base_url', 'title' => 'Custom API Base URL (Optional)', 'type' => 'text'],
            ['name' => 'active', 'title' => 'Status', 'type' => 'boolean'],
            ['name' => 'sort', 'title' => 'Sort Order', 'type' => 'text'],
        ],
    ],
];
