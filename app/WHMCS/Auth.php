<?php

declare(strict_types=1);

namespace DedicatedCart\WHMCS;

use DedicatedCart\Core\Session;
use Throwable;
use WHMCS\Database\Capsule;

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
            return false;
        }

        $this->session->regenerate();
        $this->establishSession($clientId);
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
        $this->syncWhmcsSession($clientId, $userId);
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
     * Best-effort population of WHMCS session keys so the client is recognised
     * inside the WHMCS client area within the same browser session.
     */
    private function syncWhmcsSession(int $clientId, ?int $userId): void
    {
        try {
            $_SESSION['uid'] = $userId ?? $clientId;
            $_SESSION['cid'] = $clientId;
            $_SESSION['adminid'] = $_SESSION['adminid'] ?? 0;

            if (class_exists(\WHMCS\Authentication\CurrentUser::class)
                && class_exists(\WHMCS\User\User::class)) {
                $user = $userId ? \WHMCS\User\User::find($userId) : null;
                $client = \WHMCS\User\Client::find($clientId);
                if ($user && $client && method_exists($user, 'authenticate')) {
                    // Newer WHMCS exposes a session login helper.
                    $current = new \WHMCS\Authentication\CurrentUser();
                    if (method_exists($current, 'assignUserAccount')) {
                        $current->assignUserAccount($user);
                    }
                    if (method_exists($current, 'assignClientAccount')) {
                        $current->assignClientAccount($client);
                    }
                }
            }
        } catch (Throwable $e) {
            // SSO into WHMCS session is best-effort; AutoAuth links remain the
            // guaranteed fallback. Never let this break the cart login.
            logger('syncWhmcsSession skipped', ['error' => $e->getMessage()], 'debug');
        }
    }

    /**
     * Detect a pre-existing WHMCS login (WHMCS -> cart SSO) and adopt it.
     */
    public function adoptWhmcsSessionIfPresent(): void
    {
        if ($this->session->has(self::SESSION_CLIENT)) {
            return;
        }
        try {
            if (class_exists(\WHMCS\Authentication\CurrentUser::class)) {
                $current = new \WHMCS\Authentication\CurrentUser();
                $client = method_exists($current, 'client') ? $current->client() : null;
                if ($client && isset($client->id)) {
                    $this->session->set(self::SESSION_CLIENT, (int) $client->id);
                    return;
                }
            }
            if (!empty($_SESSION['cid'])) {
                $this->session->set(self::SESSION_CLIENT, (int) $_SESSION['cid']);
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
