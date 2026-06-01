<?php

declare(strict_types=1);

namespace DedicatedCart\Core;

use function DedicatedCart\Support\config;

/**
 * Session wrapper.
 *
 * The cookie domain is configured to a shared parent domain (e.g. .domain.com)
 * so the same PHP session can be visible to both the cart (cart.domain.com)
 * and WHMCS (my.domain.com), which is the foundation of the SSO behaviour.
 */
final class Session
{
    private bool $started = false;

    public function start(): void
    {
        if ($this->started || session_status() === PHP_SESSION_ACTIVE) {
            $this->started = true;
            return;
        }

        $domain = (string) config('session.cookie_domain', '');
        $secure = (bool) config('session.secure', true);
        $lifetime = (int) config('session.lifetime', 7200);

        session_name((string) config('session.name', 'DEDICATEDCART'));
        session_set_cookie_params([
            'lifetime' => $lifetime,
            'path'     => '/',
            'domain'   => $domain,
            'secure'   => $secure,
            'httponly' => (bool) config('session.http_only', true),
            'samesite' => (string) config('session.same_site', 'Lax'),
        ]);

        session_start();
        $this->started = true;

        // Mitigate fixation: rotate id periodically.
        if (!isset($_SESSION['_created'])) {
            $_SESSION['_created'] = time();
        } elseif (time() - (int) $_SESSION['_created'] > 1800) {
            session_regenerate_id(true);
            $_SESSION['_created'] = time();
        }
    }

    /**
     * @param mixed $default
     * @return mixed
     */
    public function get(string $key, $default = null)
    {
        return $_SESSION[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public function has(string $key): bool
    {
        return isset($_SESSION[$key]);
    }

    public function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }

    public function regenerate(): void
    {
        session_regenerate_id(true);
    }

    public function destroy(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    /**
     * Flash a value available only on the next request.
     */
    public function flash(string $key, mixed $value): void
    {
        $_SESSION['_flash'][$key] = $value;
    }

    /**
     * @param mixed $default
     * @return mixed
     */
    public function getFlash(string $key, $default = null)
    {
        $value = $_SESSION['_flash'][$key] ?? $default;
        unset($_SESSION['_flash'][$key]);
        return $value;
    }

    /**
     * Persist current input so forms can be repopulated after a redirect.
     *
     * @param array<string,mixed> $input
     */
    public function flashInput(array $input): void
    {
        unset($input['password'], $input['password2'], $input['_token']);
        $_SESSION['_old_input'] = $input;
    }

    public function clearOldInput(): void
    {
        unset($_SESSION['_old_input']);
    }
}
