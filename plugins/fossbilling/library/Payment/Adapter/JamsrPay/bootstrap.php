<?php

declare(strict_types=1);

if (!class_exists(\JamsrPayPluginCore\SdkBootstrap::class)) {
    $dir = __DIR__;
    for ($i = 0; $i < 6; $i++) {
        foreach ([
            $dir . '/vendor/jamsrpay/plugin-core/src/SdkBootstrap.php',
            $dir . '/_shared/php/src/SdkBootstrap.php',
        ] as $file) {
            if (is_file($file)) {
                require_once $file;
                break 2;
            }
        }
        $parent = dirname($dir);
        if ($parent === $dir) {
            break;
        }
        $dir = $parent;
    }
}

if (class_exists(\JamsrPayPluginCore\SdkBootstrap::class)) {
    \JamsrPayPluginCore\SdkBootstrap::register(__DIR__);
}
