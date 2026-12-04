<?php

declare(strict_types=1);

if (!class_exists(\JamsrPayPluginCore\SdkBootstrap::class)) {
    $candidates = [
        __DIR__ . '/../vendor/jamsrpay/plugin-core/src/SdkBootstrap.php',
        dirname(__DIR__, 3) . '/_shared/php/src/SdkBootstrap.php',
    ];
    foreach ($candidates as $file) {
        if (is_file($file)) {
            require_once $file;
            break;
        }
    }
}

if (class_exists(\JamsrPayPluginCore\SdkBootstrap::class)) {
    \JamsrPayPluginCore\SdkBootstrap::register(dirname(__DIR__));
}
