<?php

declare(strict_types=1);

namespace DedicatedCart\WHMCS;

use DedicatedCart\Core\Session;
use Throwable;
use WHMCS\Database\Capsule;

use function DedicatedCart\Support\config;
use function DedicatedCart\Support\logger;

/**
 * Authentication bridge to WHMCS.
 *
 * Strategy (no API calls):
 *   - Modern WHMCS (8.x) stores login credentials in tblusers (email +
 *     bcrypt password) linked to tblclients via tblusers_clients. We
 *     authenticate there first.
 *   - Older installs keep the password on tblclients. We fall back to that.
 *   - Passwords are verified with password_verify() against the stored bcrypt
 *     hash, exactly as WHMCS does internally.
 *
 * SSO:
 *   - The session cookie is scoped to a shared parent domain, so the same
 *     PHP session is visible to WHMCS. When WHMCS has already authenticated a
 *     user we adopt that identity (WHMCS -> cart).
 *   - To push a cart login into WHMCS we generate a signed AutoAuth URL
 *     (cart -> WHMCS), which is WHMCS's documented SSO mechanism.
 */
final class Auth
{
    private const SESSION_CLIENT = 'cart_client_id';
    private const SESSION_USER = 'cart_user_id';

    /** @var array<string,mixed>|null */
    private ?array $cachedClient = null;

    public function __construct(private Session $session, private Bootstrap $whmcs)
    {
    }

    /**
     * Attempt to authenticate a client by email + password.
     */
    public function login(string $email, string $password): bool
    {
        $email = strtolower(trim($email));

        $clientId = $this->verifyViaUsers($email, $password)
            ?? $this->verifyViaClients($email, $password);

        if ($clientId === null) {
            logger('auth.login failed', ['email' => $email, 'sid' => session_id()], 'debug');
            return false;
        }

        $this->session->regenerate();
        $this->establishSession($clientId);

        logger('auth.login success', [
            'email'     => $email,
            'client_id' => $clientId,
            'sid'       => session_id(),
            'sname'     => session_name(),
            // Read straight back to prove the value persisted into the session.
            'readback'  => $_SESSION[self::SESSION_CLIENT] ?? null,
        ], 'debug');

        return true;
    }

    /**
     * Mark a client as logged in (used right after registration or social SSO).
     */
    public function loginById(int $clientId): void
    {
        $this->session->regenerate();
        $this->establishSession($clientId);
    }

    private function establishSession(int $clientId): void
    {
        $this->session->set(self::SESSION_CLIENT, $clientId);
        $userId = $this->ownerUserId($clientId);
        if ($userId !== null) {
            $this->session->set(self::SESSION_USER, $userId);
        }
        $this->cachedClient = null;
    }

    /**
     * @return int|null Client id when credentials match a WHMCS user.
     */
    private function verifyViaUsers(string $email, string $password): ?int
    {
        try {
            if (!Capsule::schema()->hasTable('tblusers')) {
                return null;
            }
            $user = Capsule::table('tblusers')->where('email', $email)->first();
            if (!$user || !password_verify($password, (string) $user->password)) {
                return null;
            }
            // Resolve the owning client for this user.
            $relation = Capsule::table('tblusers_clients')
                ->where('auth_user_id', $user->id)
                ->orderBy('owner', 'desc')
                ->first();
            if ($relation) {
                return (int) $relation->client_id;
            }
            // Some installs map the user id directly to the client id.
            $client = Capsule::table('tblclients')->where('email', $email)->first();
            return $client ? (int) $client->id : null;
        } catch (Throwable $e) {
            logger('verifyViaUsers failed', ['error' => $e->getMessage()], 'error');
            return null;
        }
    }

    private function verifyViaClients(string $email, string $password): ?int
    {
        try {
            $client = Capsule::table('tblclients')->where('email', $email)->first();
            if (!$client || empty($client->password)) {
                return null;
            }
            if (password_verify($password, (string) $client->password)) {
                return (int) $client->id;
            }
            return null;
        } catch (Throwable $e) {
            logger('verifyViaClients failed', ['error' => $e->getMessage()], 'error');
            return null;
        }
    }

    private function ownerUserId(int $clientId): ?int
    {
        try {
            if (!Capsule::schema()->hasTable('tblusers_clients')) {
                return null;
            }
            $row = Capsule::table('tblusers_clients')
                ->where('client_id', $clientId)
                ->where('owner', 1)
                ->first();
            return $row ? (int) $row->auth_user_id : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * Read the currently authenticated WHMCS client id (if any) while WHMCS's
     * own session is still active - i.e. BEFORE the cart switches to its own
     * isolated session. Returns null when no WHMCS client is logged in (or the
     * WHMCS session cookie isn't shared across this subdomain).
     */
    public function detectWhmcsClientId(): ?int
    {
        try {
            if (class_exists(\WHMCS\Authentication\CurrentUser::class)) {
                $current = new \WHMCS\Authentication\CurrentUser();
                if (method_exists($current, 'client')) {
                    $client = $current->client();
                    if ($client && isset($client->id)) {
                        return (int) $client->id;
                    }
                }
            }
        } catch (Throwable $e) {
            // ignore - fall through to raw session keys
        }
        if (!empty($_SESSION['cid'])) {
            return (int) $_SESSION['cid'];
        }
        return null;
    }

    /**
     * Adopt the given WHMCS client id into the cart session when the visitor is
     * not already signed in (WHMCS -> cart SSO). Validates the client exists.
     */
    public function adoptIfGuest(int $clientId): void
    {
        if ($clientId <= 0 || $this->check()) {
            return;
        }
        try {
            if (Capsule::table('tblclients')->where('id', $clientId)->exists()) {
                $this->session->set(self::SESSION_CLIENT, $clientId);
                $this->cachedClient = null;
            }
        } catch (Throwable $e) {
            // ignore
        }
    }

    public function check(): bool
    {
        return $this->id() !== null;
    }

    public function id(): ?int
    {
        $id = $this->session->get(self::SESSION_CLIENT);
        return $id ? (int) $id : null;
    }

    /**
     * Current client as an associative array (or null when guest).
     *
     * @return array<string,mixed>|null
     */
    public function client(): ?array
    {
        if ($this->cachedClient !== null) {
            return $this->cachedClient;
        }
        $id = $this->id();
        if ($id === null) {
            return null;
        }
        try {
            $client = Capsule::table('tblclients')->where('id', $id)->first();
            $this->cachedClient = $client ? (array) $client : null;
        } catch (Throwable $e) {
            $this->cachedClient = null;
        }
        return $this->cachedClient;
    }

    public function logout(): void
    {
        $this->session->forget(self::SESSION_CLIENT);
        $this->session->forget(self::SESSION_USER);
        unset($_SESSION['uid'], $_SESSION['cid']);
        $this->cachedClient = null;
        $this->session->regenerate();
    }

    /**
     * Generate a WHMCS Single Sign-On URL via the modern CreateSsoToken local
     * API. This logs the client straight into the client area. The legacy
     * AutoAuth (dologin.php?email&timestamp&hash) was deprecated in WHMCS 8.x
     * and no longer auto-logs in, which is why SSO "wasn't logging in".
     * Returns null when WHMCS isn't booted or the client can't be resolved.
     */
    public function ssoUrl(string $destination = 'clientarea:home', string $redirectPath = ''): ?string
    {
        $client = $this->client();
        if ($client === null) {
            return null;
        }

        $params = ['client_id' => (int) $client['id']];
        if ($redirectPath !== '') {
            $params['destination'] = 'sso:custom-redirect';
            $params['sso_redirect_path'] = '/' . ltrim($redirectPath, '/');
        } else {
            $params['destination'] = $destination;
        }

        // 1) In-process local API - no API credentials, IP allowlist, network or
        //    SSL involved. WHMCS is already booted (init.php). CreateSsoToken
        //    needs an admin context, so run it as the first active admin.
        if (function_exists('localAPI')) {
            try {
                $admin = $this->firstAdminUsername();
                $res = localAPI('CreateSsoToken', $params, $admin);
                if (($res['result'] ?? '') === 'success' && !empty($res['redirect_url'])) {
                    return (string) $res['redirect_url'];
                }
                logger('WHMCS CreateSsoToken (local) failed', ['message' => $res['message'] ?? ($res['result'] ?? 'unknown'), 'admin' => $admin], 'error');
            } catch (Throwable $e) {
                logger('WHMCS CreateSsoToken (local) error', ['error' => $e->getMessage()], 'error');
            }
        }

        // 2) Remote API fallback (uses WHMCS_API_* credentials from .env).
        $res = $this->remoteApi('CreateSsoToken', $params);
        if (($res['result'] ?? '') === 'success' && !empty($res['redirect_url'])) {
            return (string) $res['redirect_url'];
        }

        return null;
    }

    /**
     * First active WHMCS admin username, used as the admin context for
     * in-process localAPI calls (CreateSsoToken requires admin permissions).
     */
    private function firstAdminUsername(): string
    {
        try {
            $username = Capsule::table('tbladmins')
                ->where('disabled', 0)
                ->orderBy('id')
                ->value('username');
            return (string) ($username ?? '');
        } catch (Throwable $e) {
            return '';
        }
    }

    /**
     * Call the WHMCS remote API (includes/api.php) with API credentials.
     *
     * @param array<string,mixed> $params
     * @return array<string,mixed>
     */
    private function remoteApi(string $action, array $params): array
    {
        $url = (string) config('whmcs.api_url', '');
        $identifier = (string) config('whmcs.api_identifier', '');
        $secret = (string) config('whmcs.api_secret', '');
        if ($url === '' || $identifier === '' || $secret === '') {
            return [];
        }

        $payload = array_merge($params, [
            'action'       => $action,
            'identifier'   => $identifier,
            'secret'       => $secret,
            'responsetype' => 'json',
        ]);

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        // Pass the array directly (multipart/form-data) exactly as the WHMCS
        // API docs show - some api.php setups don't parse a urlencoded body.
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        $raw = curl_exec($ch);
        $error = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false) {
            logger('WHMCS API unreachable', ['action' => $action, 'error' => $error], 'error');
            return ['_error' => 'curl: ' . $error];
        }
        $decoded = json_decode((string) $raw, true);
        if (!is_array($decoded)) {
            logger('WHMCS API non-JSON response', ['action' => $action, 'status' => $status, 'raw' => substr((string) $raw, 0, 300)], 'error');
            return ['_error' => 'non-json (HTTP ' . $status . ')', '_raw' => substr((string) $raw, 0, 300)];
        }
        if (($decoded['result'] ?? '') !== 'success') {
            logger('WHMCS API error', ['action' => $action, 'status' => $status, 'message' => $decoded['message'] ?? 'unknown'], 'error');
        }
        return $decoded;
    }

    /**
     * Debug helper: the raw CreateSsoToken response for the current client.
     *
     * @return array<string,mixed>
     */
    public function ssoApiRaw(string $destination = 'clientarea:home'): array
    {
        $client = $this->client();
        if ($client === null) {
            return ['_error' => 'not_authenticated'];
        }
        if ((string) config('whmcs.api_url', '') === '') {
            return ['_error' => 'api_url_not_configured'];
        }
        return $this->remoteApi('CreateSsoToken', ['client_id' => (int) $client['id'], 'destination' => $destination]);
    }

    /**
     * Build a signed WHMCS AutoAuth URL that logs the client into the WHMCS
     * client area and optionally redirects to a destination (e.g. invoice).
     *
     * Requires $api_access_key (AutoAuthKey) to be set in WHMCS
     * configuration.php and AutoAuth enabled.
     */
    public function autoAuthUrl(string $goto = 'clientarea.php'): ?string
    {
        $client = $this->client();
        if ($client === null) {
            return null;
        }

        $key = (string) $this->whmcs->configValue('api_access_key', '');
        $base = $this->whmcs->clientAreaUrl();
        if ($key === '' || $base === '') {
            return null;
        }

        $email = (string) $client['email'];
        $timestamp = time();
        $hash = sha1($email . $timestamp . $key);

        return $base . '/dologin.php?' . http_build_query([
            'email'     => $email,
            'timestamp' => $timestamp,
            'hash'      => $hash,
            'goto'      => $goto,
        ]);
    }
}
