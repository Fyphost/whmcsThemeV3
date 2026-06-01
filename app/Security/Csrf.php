<?php

declare(strict_types=1);

namespace DedicatedCart\Security;

use DedicatedCart\Core\Session;

/**
 * CSRF token management. A per-session token is generated and must accompany
 * every state-changing request (form field "_token" or header "X-CSRF-Token").
 */
final class Csrf
{
    private const SESSION_KEY = '_csrf_token';

    public function __construct(private Session $session)
    {
    }

    public function token(): string
    {
        $token = $this->session->get(self::SESSION_KEY);
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $this->session->set(self::SESSION_KEY, $token);
        }
        return $token;
    }

    public function validate(?string $token): bool
    {
        $stored = $this->session->get(self::SESSION_KEY);
        if (!is_string($stored) || !is_string($token) || $token === '') {
            return false;
        }
        return hash_equals($stored, $token);
    }

    /**
     * Render a hidden input field for HTML forms.
     */
    public function field(): string
    {
        return '<input type="hidden" name="_token" value="' . $this->token() . '">';
    }

    public function rotate(): void
    {
        $this->session->forget(self::SESSION_KEY);
        $this->token();
    }
}
