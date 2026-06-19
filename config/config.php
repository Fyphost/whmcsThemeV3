<?php

/**
 * Central application configuration.
 *
 * Values are resolved from environment variables (loaded from .env by the
 * bootstrap). The env() helper provides sensible defaults so the app remains
 * functional even when an optional value is missing.
 */

declare(strict_types=1);

use function DedicatedCart\Support\env;

return [
    'app' => [
        'name'     => env('APP_NAME', 'Dedicated Server Cart'),
        'env'      => env('APP_ENV', 'production'),
        'debug'    => env('APP_DEBUG', false),
        'url'      => rtrim((string) env('APP_URL', 'https://cart.domain.com'), '/'),
        'key'      => env('APP_KEY', ''),
        'timezone' => env('APP_TIMEZONE', 'UTC'),
    ],

    'whmcs' => [
        // Absolute path to the WHMCS root that holds init.php + configuration.php.
        'path'       => rtrim((string) env('WHMCS_PATH', '/var/www/whmcs'), '/'),
        'url'        => rtrim((string) env('WHMCS_URL', ''), '/'),
        'system_url' => env('WHMCS_SYSTEM_URL', ''),
    ],

    'session' => [
        'name'          => env('SESSION_NAME', 'DEDICATEDCART'),
        'cookie_domain' => env('SESSION_COOKIE_DOMAIN', ''),
        'secure'        => env('SESSION_SECURE', true),
        'lifetime'      => (int) env('SESSION_LIFETIME', 7200),
        'http_only'     => true,
        'same_site'     => 'Lax',
    ],

    'database' => [
        // When true, the DB connection is read straight from WHMCS
        // configuration.php after WHMCS is bootstrapped (recommended).
        'use_whmcs_config' => env('DB_USE_WHMCS_CONFIG', true),
        'host'             => env('DB_HOST', '127.0.0.1'),
        'port'             => (int) env('DB_PORT', 3306),
        'database'         => env('DB_DATABASE', ''),
        'username'         => env('DB_USERNAME', ''),
        'password'         => env('DB_PASSWORD', ''),
        'charset'          => 'utf8mb4',
        'collation'        => 'utf8mb4_unicode_ci',
    ],

    // Catalogue behaviour. There is no on-site product browsing: products are
    // entered via order.php?pid=...; the homepage/catalogue redirect here.
    'catalog' => [
        'url' => rtrim((string) env('CATALOG_URL', 'https://www.fyphost.com'), '/'),
        // Optional explicit product-type mapping. Format: "gid:type,gid:type"
        // where type is one of: hosting | vps | dedicated | other.
        // Anything not listed is auto-detected from the server module + name.
        'type_map' => (static function (): array {
            $map = [];
            foreach (array_filter(explode(',', (string) env('PRODUCT_TYPE_MAP', ''))) as $pair) {
                $parts = explode(':', trim($pair), 2);
                if (count($parts) === 2 && is_numeric($parts[0])) {
                    $map[(int) $parts[0]] = trim($parts[1]);
                }
            }
            return $map;
        })(),
    ],

    'domain' => [
        // Whois/availability API: POST {"domain":"example.com"}.
        'api_url' => rtrim((string) env('DOMAIN_API_URL', 'https://getapi-whois.fyphost.net'), '/'),
        'api_key' => (string) env('DOMAIN_API_KEY', ''),
        // Headline value of the free domain, expressed in the store's DEFAULT
        // currency. Used for the "Save ₹1,199.00" upsell when a plan qualifies
        // for a free domain only on annual+ terms. Converted to the customer's
        // currency using the WHMCS currency rate.
        'free_value' => (float) env('DOMAIN_FREE_VALUE', 1199),
    ],

    'cart' => [
        // Marketing "You saved …" figure shown on the cart/checkout summary,
        // expressed as a multiple of the order total (e.g. 1.6 => the customer
        // is shown savings worth 1.6x of what they are paying today).
        'savings_multiplier' => (float) env('CART_SAVINGS_MULTIPLIER', 1.6),
    ],

    'payments' => [
        'razorpay' => [
            'key_id'         => env('RAZORPAY_KEY_ID', ''),
            'key_secret'     => env('RAZORPAY_KEY_SECRET', ''),
            'webhook_secret' => env('RAZORPAY_WEBHOOK_SECRET', ''),
            // WHMCS gateway module name used when writing the payment record.
            'gateway'        => 'razorpay',
        ],
        'paypal' => [
            'mode'          => env('PAYPAL_MODE', 'live'),
            'client_id'     => env('PAYPAL_CLIENT_ID', ''),
            'client_secret' => env('PAYPAL_CLIENT_SECRET', ''),
            'webhook_id'    => env('PAYPAL_WEBHOOK_ID', ''),
            'gateway'       => 'paypalcheckout',
        ],
    ],

    'admin' => [
        'allowed_users' => array_filter(array_map(
            'trim',
            explode(',', (string) env('ADMIN_ALLOWED_USERS', 'admin'))
        )),
    ],

    'abandoned_cart' => [
        'after_minutes'     => (int) env('ABANDONED_CART_AFTER_MINUTES', 60),
        'max_reminders'     => (int) env('ABANDONED_CART_MAX_REMINDERS', 3),
        'reminder_gap_hours' => (int) env('ABANDONED_CART_REMINDER_GAP_HOURS', 24),
    ],

    'security' => [
        'rate_limit_max'    => (int) env('RATE_LIMIT_MAX', 60),
        'rate_limit_window' => (int) env('RATE_LIMIT_WINDOW', 60),
    ],
];
