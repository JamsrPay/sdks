<?php

if (Input::exists()) {
    if (Token::check()) {
        StoreConfig::set('jamsrpay/api_key', trim((string) Input::get('api_key')));
        StoreConfig::set('jamsrpay/webhook_secret', trim((string) Input::get('webhook_secret')));
        StoreConfig::set('jamsrpay/base_url', trim((string) Input::get('base_url')));
        Session::flash('gateways_success', $language->get('admin', 'successfully_updated'));
        Redirect::to(URL::build('/panel/store/gateways'));
    } else {
        $errors = [$language->get('general', 'invalid_token')];
    }
}
