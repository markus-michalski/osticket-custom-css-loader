<?php

/**
 * Smoke test for PHP 8.0, which the plugin does not support: the plugin file must load,
 * stay inactive and leave the response untouched. PHPUnit needs PHP 8.1, so CI
 * runs this with PHP 8.0: php tests/unsupported-php-smoke.php
 */

declare(strict_types=1);

$log = tempnam(sys_get_temp_dir(), 'css-loader-smoke');
ini_set('log_errors', '1');
ini_set('error_log', $log);

require __DIR__ . '/Mocks/OsTicketMocks.php';
require __DIR__ . '/../class.CustomCssLoaderPlugin.php';

$level = ob_get_level();
(new CustomCssLoaderPlugin())->bootstrap();

$message = (string) file_get_contents($log);
unlink($log);

$failures = array_keys(array_filter([
    'PHP version is not older than 8.1' => PHP_VERSION_ID >= 80100,
    'output buffer was started' => ob_get_level() !== $level,
    'plugin reports a usable autoloader' => CustomCssLoaderPlugin::isAutoloaderAvailable(),
    'log message does not name the PHP version' => strpos($message, 'needs PHP 8.1 or newer') === false,
    'the autoloader was loaded' => class_exists('Composer\Autoload\ClassLoader', false),
]));

if ($failures !== []) {
    fwrite(STDERR, 'FAIL: ' . implode(', ', $failures) . PHP_EOL . $message);
    exit(1);
}

echo 'OK: plugin stays inactive on PHP ' . PHP_VERSION . PHP_EOL;
