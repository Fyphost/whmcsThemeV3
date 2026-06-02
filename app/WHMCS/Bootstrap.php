<?php

declare(strict_types=1);

namespace DedicatedCart\WHMCS;

use RuntimeException;
use Throwable;

use function DedicatedCart\Support\config;
use function DedicatedCart\Support\logger;

/**
 * Bootstraps a real WHMCS installation in-process.
 *
 * Including WHMCS init.php gives us:
 *   - The Capsule ORM (WHMCS\Database\Capsule) bound to the WHMCS database
 *   - The WHMCS class autoloader (WHMCS\* models, helpers)
 *   - WHMCS global helper functions from includes/functions.php
 *   - The hook system (run_hook / logActivity etc.)
 *
 * No remote or local API is used anywhere - we talk to the same DB and reuse
 * WHMCS core code directly.
 */
final class Bootstrap
{
    private static bool $booted = false;

    /** @var array<string,mixed> Parsed values from WHMCS configuration.php */
    private array $whmcsConfig = [];

    public function __construct(private string $whmcsPath)
    {
    }

    public function boot(): void
    {
        if (self::$booted) {
            return;
        }

        $initFile = $this->whmcsPath . '/init.php';
        if (!is_file($initFile)) {
            throw new RuntimeException(
                "WHMCS init.php not found at {$initFile}. Set WHMCS_PATH in your .env."
            );
        }

        // Define the client-area context constant BEFORE including init.php so
        // WHMCS loads the correct environment and starts its client-area session.
        // We deliberately let WHMCS own the session and share it (the cart starts
        // its session AFTER this boot), which keeps login state consistent.
        if (!defined('CLIENTAREA')) {
            define('CLIENTAREA', true);
        }

        try {
            require $initFile;
        } catch (Throwable $e) {
            logger('Failed to bootstrap WHMCS', ['error' => $e->getMessage()], 'error');
            throw new RuntimeException('Unable to bootstrap WHMCS: ' . $e->getMessage(), 0, $e);
        }

        if (!class_exists(\WHMCS\Database\Capsule::class)) {
            throw new RuntimeException(
                'WHMCS bootstrapped but Capsule is unavailable. Check your WHMCS version/path.'
            );
        }

        $this->loadWhmcsConfig();

        self::$booted = true;
    }

    public function isBooted(): bool
    {
        return self::$booted;
    }

    /**
     * Parse a handful of values out of WHMCS configuration.php that we need
     * (cc_encryption_hash for AutoAuth SSO, system URL, db name, license).
     */
    private function loadWhmcsConfig(): void
    {
        $configFile = $this->whmcsPath . '/configuration.php';
        if (!is_file($configFile)) {
            return;
        }

        // configuration.php declares $db_*, $cc_encryption_hash, $templates_compiledir...
        // Capture them in an isolated scope.
        $vars = (static function (string $file): array {
            include $file;
            return get_defined_vars();
        })($configFile);

        unset($vars['file']);
        $this->whmcsConfig = $vars;
    }

    /**
     * @param mixed $default
     * @return mixed
     */
    public function configValue(string $key, $default = null)
    {
        return $this->whmcsConfig[$key] ?? $default;
    }

    public function path(): string
    {
        return $this->whmcsPath;
    }

    /**
     * Public client area URL used for SSO redirects.
     */
    public function clientAreaUrl(): string
    {
        $url = (string) config('whmcs.url', '');
        if ($url !== '') {
            return rtrim($url, '/');
        }
        $systemUrl = (string) ($this->whmcsConfig['SystemURL'] ?? config('whmcs.system_url', ''));
        return rtrim($systemUrl, '/');
    }
}
