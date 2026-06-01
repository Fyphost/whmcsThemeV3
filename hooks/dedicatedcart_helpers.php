<?php

/**
 * Shared helpers for the Dedicated Cart WHMCS hooks.
 *
 * These hook files live in your WHMCS installation's includes/hooks/ directory
 * (copy or symlink the whole /hooks folder there). They run *inside* WHMCS, so
 * Capsule and all WHMCS functions are already available - no API calls.
 *
 * Set the DEDICATED_CART_PATH environment variable (or edit the default below)
 * to the absolute path of the cart application so the hooks can reach its
 * autoloader for the abandoned-cart service.
 */

declare(strict_types=1);

use WHMCS\Database\Capsule;

if (!function_exists('dedicatedcart_root')) {
    function dedicatedcart_root(): string
    {
        $env = getenv('DEDICATED_CART_PATH');
        // Default assumes the cart lives alongside WHMCS; adjust as needed.
        return $env !== false && $env !== '' ? rtrim($env, '/') : '/var/www/cart';
    }
}

if (!function_exists('dedicatedcart_boot')) {
    /**
     * Load the cart's Composer autoloader + environment once, so hooks can use
     * the cart's service classes (e.g. the abandoned-cart processor).
     */
    function dedicatedcart_boot(): bool
    {
        static $booted = null;
        if ($booted !== null) {
            return $booted;
        }
        $root = dedicatedcart_root();
        $autoload = $root . '/vendor/autoload.php';
        if (!is_file($autoload)) {
            return $booted = false;
        }
        require_once $autoload;
        if (class_exists(\Dotenv\Dotenv::class) && is_file($root . '/.env')) {
            \Dotenv\Dotenv::createImmutable($root)->safeLoad();
        }
        if (class_exists(\DedicatedCart\Core\Config::class) && !\DedicatedCart\Core\Config::isLoaded()) {
            \DedicatedCart\Core\Config::load(require $root . '/config/config.php');
        }
        return $booted = true;
    }
}

if (!function_exists('dedicatedcart_log_event')) {
    /**
     * Write an analytics/audit row to custom_activity_logs. Never throws.
     *
     * @param array<string,mixed> $data
     */
    function dedicatedcart_log_event(string $eventType, array $data = [], ?int $clientId = null): void
    {
        try {
            if (!Capsule::schema()->hasTable('custom_activity_logs')) {
                return;
            }
            Capsule::table('custom_activity_logs')->insert([
                'event_type' => $eventType,
                'event_data' => json_encode($data, JSON_UNESCAPED_SLASHES),
                'client_id'  => $clientId,
                'session_id' => null,
                'ip_address' => null,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            // Logging must never break WHMCS automation.
        }
    }
}
