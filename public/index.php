<?php

/**
 * Front controller for the Dedicated Server Cart.
 *
 * Web root for cart.domain.com points here. All requests are routed through
 * this single entry point. WHMCS is bootstrapped lazily by the integration
 * layer (init.php) so we share its Capsule DB connection and class autoloader.
 */

declare(strict_types=1);

use DedicatedCart\Core\Application;

define('DEDICATED_CART_START', microtime(true));

// Buffer all output. Bootstrapping WHMCS (init.php) can emit stray output or
// notices; without a buffer that would commit HTTP headers early and prevent
// our session cookie from being set - which looks exactly like "login won't
// stick". The buffer is flushed when the Response is sent.
ob_start();

/** @var Application $app */
$app = require dirname(__DIR__) . '/bootstrap/app.php';

$app->run();
