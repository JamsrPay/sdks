<?php

use Illuminate\Support\Facades\Route;
use Paymenter\Extensions\Gateways\JamsrPay\JamsrPayExtension;

Route::post('/extensions/jamsrpay/webhook', [JamsrPayExtension::class, 'webhook'])
    ->name('extensions.gateways.jamsrpay.webhook');
