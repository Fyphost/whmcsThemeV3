<?php

/**
 * Application bootstrap.
 *
 * Loads the autoloader, environment variables and configuration, then builds
 * and returns the Application instance. Shared by the web front controller
 * (public/index.php) and the CLI console (bin/console).
 */

declare(strict_types=1);

use DedicatedCart\Core\Application;
use DedicatedCart\Core\Config;

use function DedicatedCart\Support\env;

$root = dirname(__DIR__);

// --- Composer autoloader -----------------------------------------------------
$autoload = $root . '/vendor/autoload.php';
if (!is_file($autoload)) {
    http_response_code(500);
    exit("Dependencies are not installed. Run \"composer install\" in the cart root.\n");
}
require $autoload;

// --- Environment -------------------------------------------------------------
if (class_exists(\Dotenv\Dotenv::class) && is_file($root . '/.env')) {
    \Dotenv\Dotenv::createImmutable($root)->safeLoad();
}

// --- Configuration -----------------------------------------------------------
Config::load(require $root . '/config/config.php');

// --- Timezone + error display ------------------------------------------------
date_default_timezone_set((string) Config::get('app.timezone', 'UTC'));

if (Config::get('app.debug')) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
    ini_set('display_errors', '0');
}

// --- Build application -------------------------------------------------------
return new Application($root);
