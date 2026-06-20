<?php

declare(strict_types=1);

namespace DedicatedCart\Core;

/**
 * Lightweight HTTP request wrapper around PHP superglobals.
 */
final class Request
{
    /** @var array<string,mixed> */
    private array $query;
    /** @var array<string,mixed> */
    private array $post;
    /** @var array<string,mixed> */
    private array $server;
    /** @var array<string,mixed> */
    private array $cookies;
    /** @var array<string,mixed> */
    private array $files;
    private ?array $json = null;

    public function __construct(
        array $query,
        array $post,
        array $server,
        array $cookies,
        array $files
    ) {
        $this->query = $query;
        $this->post = $post;
        $this->server = $server;
        $this->cookies = $cookies;
        $this->files = $files;
    }

    public static function capture(): self
    {
        return new self($_GET, $_POST, $_SERVER, $_COOKIE, $_FILES);
    }

    public function method(): string
    {
        $method = strtoupper((string) ($this->server['REQUEST_METHOD'] ?? 'GET'));
        // Support HTML form method spoofing.
        if ($method === 'POST' && isset($this->post['_method'])) {
            $method = strtoupper((string) $this->post['_method']);
        }
        return $method;
    }

    public function isPost(): bool
    {
        return $this->method() === 'POST';
    }

    public function path(): string
    {
        // Allow the intended route to be supplied explicitly via "__route".
        // Some nginx setups only forward GET (not POST) for clean/extensionless
        // URLs to the front controller, so the browser can POST directly to
        // /index.php?__route=/api/... and we resolve the real route here.
        $override = (string) ($this->query['__route'] ?? '');
        if ($override !== '') {
            $overridePath = parse_url($override, PHP_URL_PATH);
            $path = '/' . trim((string) ($overridePath ?: $override), '/');
            return $path === '/' ? '/' : $path;
        }

        $uri = (string) ($this->server['REQUEST_URI'] ?? '/');
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        $path = '/' . trim($path, '/');
        return $path === '/' ? '/' : $path;
    }

    public function isAjax(): bool
    {
        $header = strtolower((string) ($this->server['HTTP_X_REQUESTED_WITH'] ?? ''));
        if ($header === 'xmlhttprequest') {
            return true;
        }
        $accept = strtolower((string) ($this->server['HTTP_ACCEPT'] ?? ''));
        return str_contains($accept, 'application/json');
    }

    public function ip(): string
    {
        foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'] as $key) {
            if (!empty($this->server[$key])) {
                $ip = explode(',', (string) $this->server[$key])[0];
                return trim($ip);
            }
        }
        return '0.0.0.0';
    }

    public function userAgent(): string
    {
        return (string) ($this->server['HTTP_USER_AGENT'] ?? '');
    }

    public function header(string $name, ?string $default = null): ?string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        $value = $this->server[$key] ?? null;
        return $value !== null ? (string) $value : $default;
    }

    /**
     * @param mixed $default
     * @return mixed
     */
    public function input(string $key, $default = null)
    {
        if (array_key_exists($key, $this->post)) {
            return $this->post[$key];
        }
        if (array_key_exists($key, $this->query)) {
            return $this->query[$key];
        }
        $json = $this->json();
        return $json[$key] ?? $default;
    }

    public function string(string $key, string $default = ''): string
    {
        $value = $this->input($key, $default);
        return is_scalar($value) ? trim((string) $value) : $default;
    }

    public function int(string $key, int $default = 0): int
    {
        $value = $this->input($key, $default);
        return is_numeric($value) ? (int) $value : $default;
    }

    public function float(string $key, float $default = 0.0): float
    {
        $value = $this->input($key, $default);
        return is_numeric($value) ? (float) $value : $default;
    }

    public function has(string $key): bool
    {
        return $this->input($key) !== null;
    }

    /**
     * @param array<string,mixed> $default
     * @return array<string,mixed>
     */
    public function array(string $key, array $default = []): array
    {
        $value = $this->input($key, $default);
        return is_array($value) ? $value : $default;
    }

    /**
     * @return array<string,mixed>
     */
    public function all(): array
    {
        return array_merge($this->query, $this->post, $this->json() ?? []);
    }

    /**
     * @return array<string,mixed>|null
     */
    public function json(): ?array
    {
        if ($this->json !== null) {
            return $this->json;
        }
        $contentType = strtolower((string) ($this->server['CONTENT_TYPE'] ?? ''));
        if (str_contains($contentType, 'application/json')) {
            $raw = file_get_contents('php://input') ?: '';
            $decoded = json_decode($raw, true);
            $this->json = is_array($decoded) ? $decoded : [];
        } else {
            $this->json = [];
        }
        return $this->json;
    }

    public function cookie(string $key, ?string $default = null): ?string
    {
        $value = $this->cookies[$key] ?? null;
        return $value !== null ? (string) $value : $default;
    }

    public function bearerToken(): ?string
    {
        $auth = (string) ($this->server['HTTP_AUTHORIZATION'] ?? '');
        if (preg_match('/Bearer\s+(.+)/i', $auth, $m)) {
            return trim($m[1]);
        }
        return null;
    }
}
