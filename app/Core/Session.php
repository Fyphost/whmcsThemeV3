<?php

declare(strict_types=1);

namespace DedicatedCart\Core;

use function DedicatedCart\Support\config;

/**
 * Session wrapper.
 *
 * Cookie attributes are resolved adaptively so the session always persists:
 *   - The cookie domain is only applied when it actually matches the current
 *     host. A mismatched domain (e.g. ".domain.com" while browsing localhost or
 *     a different host) makes the browser silently DROP the cookie, which looks
 *     exactly like "login doesn't stick". In that case we fall back to a
 *     host-only cookie.
 *   - The "Secure" flag is only set on real HTTPS requests; otherwise the
 *     browser would refuse to send the cookie back over plain HTTP.
 *   - After start()/regenerate() we re-assert the cookie explicitly so nothing
 *     loaded afterwards (e.g. WHMCS init.php) can overwrite it with
 *     incompatible attributes.
 *
 * Setting SESSION_COOKIE_DOMAIN to a shared parent domain (".domain.com") still
 * enables cross-subdomain SSO between the cart and WHMCS - it is simply ignored
 * when it cannot possibly apply to the current request.
 */
final class Session
{
    private bool $started = false;

    /** Whether this class started (and therefore owns the cookie for) the session. */
    private bool $ownsSession = false;

    /** @var array<string,mixed> Resolved cookie params for the request. */
    private array $cookieParams = [];

    public function start(): void
    {
        if ($this->started) {
            return;
        }

        // If WHMCS (booted before us) already started a session, CLOSE it so we
        // can run our own fully-controlled, persistent session. Sharing WHMCS's
        // session proved fragile - WHMCS could change its name/cookie or close
        // it, losing our login state. An isolated session keyed by our own
        // cookie is reliable across requests.
        if (session_status() === PHP_SESSION_ACTIVE) {
            @session_write_close();
        }

        $this->ownsSession = true;
        $this->cookieParams = $this->resolveCookieParams();
        $this->configureSavePath();

        session_name((string) config('session.name', 'DEDICATEDCART'));
        session_set_cookie_params($this->cookieParams);

        // CRITICAL: after closing WHMCS's session above, PHP still holds
        // WHMCS's session id in memory. A plain session_start() would REUSE
        // that id and ignore our own cookie - so the cart login written under
        // our cookie's id on one request is read back under WHMCS's id on the
        // next, and the visitor is silently treated as a guest ("login doesn't
        // stick"). Re-seed the id from OUR cookie (or mint a brand-new id for a
        // first-time visitor) so the cart session is always keyed to the cookie
        // the browser actually returns - never to WHMCS's leftover id.
        $cookieName = session_name();
        $presented = isset($_COOKIE[$cookieName]) ? (string) $_COOKIE[$cookieName] : '';
        if ($presented !== '' && $this->isValidSessionId($presented)) {
            session_id($presented);
        } else {
            session_id(session_create_id());
        }

        @session_start();
        $this->started = true;

        // Re-assert the cookie with our exact attributes so later code cannot
        // replace it with a dropped/secure-only cookie.
        $this->sendCookie();

        $this->touchCreated();
    }

    /**
     * Validate that a presented session id is well-formed before we adopt it,
     * so a malformed cookie can't trigger a session_start() warning. This
     * mirrors PHP's own accepted id alphabet (session.sid_* settings) and stays
     * permissive enough for any id we generate ourselves.
     */
    private function isValidSessionId(string $id): bool
    {
        return $id !== ''
            && strlen($id) <= 256
            && preg_match('/^[A-Za-z0-9,\-]+$/', $id) === 1;
    }

    /**
     * Use an application-local, writable directory for session files so the
     * cart never silently fails to persist sessions because the default PHP
     * session.save_path isn't writable by this site's user (a common cause of
     * "login doesn't stick" on shared hosting). Only applied to our own session.
     */
    private function configureSavePath(): void
    {
        try {
            $dir = \DedicatedCart\Support\storage_path('sessions');
            if (!is_dir($dir)) {
                @mkdir($dir, 0770, true);
            }
            if (is_dir($dir) && is_writable($dir)) {
                session_save_path($dir);
                ini_set('session.gc_maxlifetime', (string) max(7200, (int) config('session.lifetime', 7200)));
            }
        } catch (\Throwable $e) {
            // Fall back to the PHP default save path.
        }
    }

    /**
     * Periodically rotate the session id to mitigate fixation.
     */
    private function touchCreated(): void
    {
        if (!isset($_SESSION['_created'])) {
            $_SESSION['_created'] = time();
        } elseif (time() - (int) $_SESSION['_created'] > 1800) {
            $this->regenerate();
            $_SESSION['_created'] = time();
        }
    }

    /**
     * Resolve cookie parameters that are guaranteed to be accepted + returned
     * by the browser for the current request.
     *
     * @return array{lifetime:int,path:string,domain:string,secure:bool,httponly:bool,samesite:string}
     */
    private function resolveCookieParams(): array
    {
        $domain = trim((string) config('session.cookie_domain', ''));
        if ($domain !== '' && !$this->domainMatchesHost($domain)) {
            // Configured domain can't apply to this host -> use a host-only
            // cookie instead of one the browser would silently discard.
            $domain = '';
        }

        // Only mark Secure on genuine HTTPS; a Secure cookie is never sent back
        // over HTTP, which would break the session in local/HTTP environments.
        $secure = $this->isHttps() && (bool) config('session.secure', true);

        return [
            'lifetime' => (int) config('session.lifetime', 7200),
            'path'     => '/',
            'domain'   => $domain,
            'secure'   => $secure,
            'httponly' => (bool) config('session.http_only', true),
            'samesite' => (string) config('session.same_site', 'Lax'),
        ];
    }

    /**
     * Explicitly (re)send the session cookie with our resolved attributes.
     * No-op when we don't own the session (WHMCS manages its own cookie).
     */
    private function sendCookie(): void
    {
        if (!$this->ownsSession || headers_sent() || $this->cookieParams === []) {
            return;
        }
        $p = $this->cookieParams;
        setcookie(session_name(), session_id(), [
            'expires'  => $p['lifetime'] > 0 ? time() + (int) $p['lifetime'] : 0,
            'path'     => $p['path'],
            'domain'   => $p['domain'],
            'secure'   => (bool) $p['secure'],
            'httponly' => (bool) $p['httponly'],
            'samesite' => $p['samesite'],
        ]);
    }

    private function isHttps(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        if ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443) {
            return true;
        }
        // Behind a reverse proxy / load balancer terminating TLS.
        $proto = strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
        return $proto === 'https';
    }

    private function domainMatchesHost(string $domain): bool
    {
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        $host = (string) preg_replace('/:\d+$/', '', $host); // strip port
        if ($host === '') {
            return false;
        }
        $needle = ltrim(strtolower($domain), '.');
        return $host === $needle || str_ends_with($host, '.' . $needle);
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
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        session_regenerate_id(true);
        // Re-send with our attributes only when we own the cookie; when sharing
        // WHMCS's session we let WHMCS's own cookie handling apply.
        if ($this->ownsSession) {
            if ($this->cookieParams === []) {
                $this->cookieParams = $this->resolveCookieParams();
            }
            $this->sendCookie();
        }
    }

    public function destroy(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            // Expire our client cookie only when we own it.
            if ($this->ownsSession && !headers_sent()) {
                $p = $this->cookieParams ?: $this->resolveCookieParams();
                setcookie(session_name(), '', [
                    'expires'  => time() - 3600,
                    'path'     => $p['path'],
                    'domain'   => $p['domain'],
                    'secure'   => (bool) $p['secure'],
                    'httponly' => (bool) $p['httponly'],
                    'samesite' => $p['samesite'],
                ]);
            }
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
