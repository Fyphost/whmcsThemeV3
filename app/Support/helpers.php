<?php

/**
 * Global helper functions, PSR-4 autoloaded via composer "files".
 */

declare(strict_types=1);

namespace DedicatedCart\Support;

use DedicatedCart\Core\Config;

if (!function_exists(__NAMESPACE__ . '\\env')) {
    /**
     * Read an environment variable with type coercion for booleans/null.
     *
     * @param mixed $default
     * @return mixed
     */
    function env(string $key, $default = null)
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);

        if ($value === false || $value === null) {
            return $default;
        }

        $lower = is_string($value) ? strtolower(trim($value)) : $value;

        return match ($lower) {
            'true', '(true)'   => true,
            'false', '(false)' => false,
            'null', '(null)'   => null,
            'empty', '(empty)' => '',
            default            => $value,
        };
    }
}

if (!function_exists(__NAMESPACE__ . '\\config')) {
    /**
     * Dot-notation access to merged configuration.
     *
     * @param mixed $default
     * @return mixed
     */
    function config(string $key, $default = null)
    {
        return Config::get($key, $default);
    }
}

if (!function_exists(__NAMESPACE__ . '\\e')) {
    /**
     * HTML-escape a value for safe output (XSS protection).
     */
    function e(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists(__NAMESPACE__ . '\\money')) {
    /**
     * Format a numeric amount with a currency prefix.
     */
    function money(float $amount, string $prefix = '', string $suffix = ''): string
    {
        return $prefix . number_format($amount, 2) . $suffix;
    }
}

if (!function_exists(__NAMESPACE__ . '\\base_path')) {
    function base_path(string $path = ''): string
    {
        $root = dirname(__DIR__, 2);
        return $path === '' ? $root : $root . DIRECTORY_SEPARATOR . ltrim($path, '/\\');
    }
}

if (!function_exists(__NAMESPACE__ . '\\storage_path')) {
    function storage_path(string $path = ''): string
    {
        return base_path('storage' . ($path !== '' ? '/' . ltrim($path, '/\\') : ''));
    }
}

if (!function_exists(__NAMESPACE__ . '\\url')) {
    /**
     * Build an absolute URL inside the cart application.
     */
    function url(string $path = ''): string
    {
        $base = rtrim((string) config('app.url'), '/');
        return $base . '/' . ltrim($path, '/');
    }
}

if (!function_exists(__NAMESPACE__ . '\\old')) {
    /**
     * Retrieve previously submitted form input flashed to the session.
     *
     * @param mixed $default
     * @return mixed
     */
    function old(string $key, $default = '')
    {
        $old = $_SESSION['_old_input'] ?? [];
        return $old[$key] ?? $default;
    }
}

if (!function_exists(__NAMESPACE__ . '\\logger')) {
    /**
     * Append a structured line to the application log.
     *
     * @param array<string,mixed> $context
     */
    function logger(string $message, array $context = [], string $level = 'info'): void
    {
        $dir = storage_path('logs');
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $line = sprintf(
            "[%s] %s: %s %s\n",
            date('Y-m-d H:i:s'),
            strtoupper($level),
            $message,
            $context ? json_encode($context, JSON_UNESCAPED_SLASHES) : ''
        );
        @file_put_contents($dir . '/app-' . date('Y-m-d') . '.log', $line, FILE_APPEND | LOCK_EX);
    }
}
