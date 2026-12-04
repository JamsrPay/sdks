<?php

declare(strict_types=1);

namespace JamsrPayPluginCore;

/**
 * Loads jamsrpay/jamsrpay-php and JamsrPayPluginCore across Composer installs,
 * standalone ZIP plugin distributions, and monorepo development checkouts.
 */
final class SdkBootstrap
{
    public static function register(string $pluginRoot): void
    {
        $localFiles = [
            $pluginRoot . '/vendor/autoload.php',
            $pluginRoot . '/vendor/jamsrpay/jamsrpay-php/src/autoload.php',
            $pluginRoot . '/vendor/jamsrpay/plugin-core/src/autoload.php',
        ];
        foreach ($localFiles as $file) {
            if (is_file($file)) {
                require_once $file;
            }
        }

        // Walk up to 6 ancestors for monorepo dev checkouts (packages/php + plugins/_shared/php).
        $dir = $pluginRoot;
        for ($i = 0; $i < 6; $i++) {
            $shared = $dir . '/_shared/php/src/autoload.php';
            $sdk = $dir . '/packages/php/src/autoload.php';
            if (is_file($shared)) {
                require_once $shared;
            }
            if (is_file($sdk)) {
                require_once $sdk;
            }
            $parent = dirname($dir);
            if ($parent === $dir) {
                break;
            }
            $dir = $parent;
        }
    }
}
