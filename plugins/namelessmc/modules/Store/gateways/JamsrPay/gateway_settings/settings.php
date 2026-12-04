<?php

if (Input::exists()) {
    if (Token::check()) {
        StoreConfig::set('jamsrpay.api_key', trim((string) Input::get('api_key')));
        StoreConfig::set('jamsrpay.webhook_secret', trim((string) Input::get('webhook_secret')));
        StoreConfig::set('jamsrpay.base_url', trim((string) Input::get('base_url')));
        Session::flash('gateways_success', $language->get('admin', 'successfully_updated'));
    } else {
        $errors = [$language->get('general', 'invalid_token')];
    }
}

$smarty->assign([
    'API_KEY_VALUE' => StoreConfig::get('jamsrpay.api_key'),
    'WEBHOOK_SECRET_VALUE' => StoreConfig::get('jamsrpay.webhook_secret'),
    'BASE_URL_VALUE' => StoreConfig::get('jamsrpay.base_url'),
    'SETTINGS_TEMPLATE' => __DIR__ . '/settings.tpl',
]);
