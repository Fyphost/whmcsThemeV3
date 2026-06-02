<?php

declare(strict_types=1);

namespace DedicatedCart\Core;

/**
 * HTTP response value object.
 */
final class Response
{
    private string $content;
    private int $status;
    /** @var array<string,string> */
    private array $headers;

    /**
     * @param array<string,string> $headers
     */
    public function __construct(string $content = '', int $status = 200, array $headers = [])
    {
        $this->content = $content;
        $this->status = $status;
        $this->headers = $headers;
    }

    public static function make(string $content, int $status = 200): self
    {
        return new self($content, $status, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /**
     * @param mixed $data
     */
    public static function json($data, int $status = 200): self
    {
        return new self(
            (string) json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            $status,
            ['Content-Type' => 'application/json; charset=UTF-8']
        );
    }

    public static function redirect(string $url, int $status = 302): self
    {
        return new self('', $status, ['Location' => $url]);
    }

    public static function notFound(string $content = 'Not Found'): self
    {
        return new self($content, 404, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    public function withHeader(string $name, string $value): self
    {
        $this->headers[$name] = $value;
        return $this;
    }

    public function setStatus(int $status): self
    {
        $this->status = $status;
        return $this;
    }

    public function send(): void
    {
        if (!headers_sent()) {
            // Discard any stray output captured in buffers (e.g. emitted while
            // bootstrapping WHMCS) so it can neither corrupt our response body
            // nor have already flushed headers. Queued Set-Cookie / Location
            // headers are NOT affected by clearing the output buffer.
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            // Dynamic pages must never be cached by the browser or a CDN
            // (e.g. Cloudflare). A cached HTML page would keep showing the
            // logged-out header after a successful login and can strip the
            // Set-Cookie header - a very common cause of "login won't stick".
            if (!isset($this->headers['Cache-Control'])) {
                $this->headers['Cache-Control'] = 'no-store, no-cache, must-revalidate, max-age=0';
                $this->headers['Pragma'] = 'no-cache';
            }
            http_response_code($this->status);
            foreach ($this->headers as $name => $value) {
                header($name . ': ' . $value, true);
            }
        }
        echo $this->content;
    }

    public function getContent(): string
    {
        return $this->content;
    }

    public function getStatus(): int
    {
        return $this->status;
    }
}
