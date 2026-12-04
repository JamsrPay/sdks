<?php

declare(strict_types=1);

namespace JamsrPay\Bagisto\Providers;

use Illuminate\Support\ServiceProvider;

class JamsrPayServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__ . '/../Routes/shop-routes.php');
    }

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../Config/paymentmethods.php', 'payment_methods');
        $this->mergeConfigFrom(__DIR__ . '/../Config/system.php', 'core');
    }
}
