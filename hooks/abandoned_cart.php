<?php

/**
 * Hook: Abandoned Cart
 *
 * Runs on every WHMCS cron pass. Detects carts that have been idle past the
 * configured threshold, flags them as abandoned (saving their state for
 * recovery) and sends spaced-out reminder emails with a one-click recovery
 * link. Delegates to the cart's AbandonedCartService when the cart autoloader
 * is reachable; otherwise it no-ops safely.
 */

declare(strict_types=1);

require_once __DIR__ . '/dedicatedcart_helpers.php';

$dedicatedcartAbandonedRunner = function (): void {
    if (!dedicatedcart_boot() || !class_exists(\DedicatedCart\Cart\AbandonedCartService::class)) {
        return;
    }
    try {
        $service = new \DedicatedCart\Cart\AbandonedCartService();
        $result = $service->process();
        dedicatedcart_log_event('abandoned_cart_cron', $result);
    } catch (\Throwable $e) {
        dedicatedcart_log_event('abandoned_cart_cron_error', ['error' => $e->getMessage()]);
    }
};

// WHMCS fires this once per cron run (typically every 5 minutes).
add_hook('AfterCronJob', 1, $dedicatedcartAbandonedRunner);

// Also expose a daily entry point for installs running the legacy daily cron.
add_hook('DailyCronJob', 1, $dedicatedcartAbandonedRunner);
