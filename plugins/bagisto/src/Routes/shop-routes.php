<?php

use Illuminate\Support\Facades\Route;
use JamsrPay\Bagisto\Http\Controllers\JamsrPayController;

Route::group(['middleware' => ['web', 'theme', 'locale', 'currency']], static function (): void {
    Route::get('/jamsrpay/redirect', [JamsrPayController::class, 'redirect'])->name('jamsrpay.redirect');
    Route::get('/jamsrpay/success', [JamsrPayController::class, 'success'])->name('jamsrpay.success');
});

Route::post('/jamsrpay/webhook', [JamsrPayController::class, 'webhook'])->name('jamsrpay.webhook');
