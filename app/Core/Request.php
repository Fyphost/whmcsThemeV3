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
     * Every value supplied for a (possibly repeated) parameter.
     *
     * PHP collapses a repeated query parameter into its LAST value only, so
     * `?domain=a.com&domain=b.com` would normally arrive as just "b.com". The
     * raw QUERY_STRING is therefore parsed to recover every occurrence, which
     * lets multi-domain links work in the natural form:
     *
     *   /cart?domain=a.com&domain=b.com&domain=c.com
     *
     * The bracketed form (`?domain[]=a.com&domain[]=b.com`), a comma-separated
     * single value, a POSTed array and a JSON array are all accepted too.
     *
     * Values are trimmed, empties dropped and duplicates removed while
     * preserving the original order.
     *
     * @return array<int,string>
     */
    public function queryList(string $key): array
    {
        $values = [];

        // 1. Raw query string - the only place repeated keys survive intact.
        $raw = (string) ($this->server['QUERY_STRING'] ?? '');
        if ($raw !== '') {
            foreach (explode('&', $raw) as $pair) {
                if ($pair === '') {
                    continue;
                }
                $parts = explode('=', $pair, 2);
                // Normalise "domain[]" / "domain[2]" down to "domain".
                $name = (string) preg_replace('/\[[^\]]*\]$/', '', urldecode($parts[0]));
                if ($name !== $key) {
                    continue;
                }
                // urldecode() also turns "+" into a space, as required.
                $values[] = isset($parts[1]) ? urldecode($parts[1]) : '';
            }
        }

        // 2. Fall back to the parsed input (POST body, JSON payload, or a
        //    single/array GET value) when the raw string yielded nothing.
        if ($values === []) {
            $value = $this->input($key);
            if (is_array($value)) {
                foreach ($value as $entry) {
                    if (is_scalar($entry)) {
                        $values[] = (string) $entry;
                    }
                }
            } elseif (is_scalar($value)) {
                $values[] = (string) $value;
            }
        }

        // 3. Allow one comma-separated value to carry a list as well.
        $expanded = [];
        foreach ($values as $value) {
            foreach (explode(',', $value) as $piece) {
                $expanded[] = trim($piece);
            }
        }

        $unique = [];
        foreach ($expanded as $value) {
            if ($value !== '' && !in_array($value, $unique, true)) {
                $unique[] = $value;
            }
        }

        return $unique;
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
