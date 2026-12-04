<?php

return [
    'jamsrpay' => [
        'code' => 'jamsrpay',
        'title' => 'JamsrPay Crypto',
        'description' => 'Pay with USDT, USDC, BTC, ETH, SOL, TRX, BNB, LTC, or POL via JamsrPay.',
        'class' => \JamsrPay\Bagisto\Payment\JamsrPayPayment::class,
        'active' => false,
        'sort' => 5,
    ],
];
