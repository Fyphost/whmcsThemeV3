<?php

declare(strict_types=1);

namespace DedicatedCart\Core;

use RuntimeException;

/**
 * Plain-PHP template engine with layout inheritance and sections.
 *
 * Usage in a template:
 *   $this->layout('layouts.app', ['title' => 'Home']);
 *   $this->section('content'); ... $this->endSection();
 *   echo $this->e($value);                 // escaped output (XSS-safe)
 *   echo $this->partial('partials.header'); // include a partial
 */
final class View
{
    private string $viewPath;

    /** @var array<string,string> Captured sections */
    private array $sections = [];
    /** @var array<int,string> Active section capture stack */
    private array $sectionStack = [];

    private ?string $layoutName = null;
    /** @var array<string,mixed> */
    private array $layoutData = [];

    /** @var array<string,mixed> Globals shared with every view */
    private array $shared = [];

    public function __construct(string $viewPath)
    {
        $this->viewPath = rtrim($viewPath, '/');
    }

    public function share(string $key, mixed $value): void
    {
        $this->shared[$key] = $value;
    }

    public function exists(string $name): bool
    {
        return is_file($this->resolve($name));
    }

    /**
     * Render a view, resolving any declared layout.
     *
     * @param array<string,mixed> $data
     */
    public function render(string $name, array $data = []): string
    {
        $this->layoutName = null;
        $this->layoutData = [];

        $content = $this->renderRaw($name, $data);

        if ($this->layoutName !== null) {
            $layout = $this->layoutName;
            $this->layoutName = null;
            $this->sections['content'] = $this->sections['content'] ?? $content;
            $content = $this->renderRaw($layout, array_merge($data, $this->layoutData));
        }

        return $content;
    }

    /**
     * @param array<string,mixed> $data
     */
    private function renderRaw(string $name, array $data): string
    {
        $file = $this->resolve($name);
        if (!is_file($file)) {
            throw new RuntimeException("View [{$name}] not found at {$file}");
        }

        $data = array_merge($this->shared, $data);
        extract($data, EXTR_SKIP);

        ob_start();
        include $file;
        return (string) ob_get_clean();
    }

    private function resolve(string $name): string
    {
        $relative = str_replace('.', '/', $name) . '.php';
        return $this->viewPath . '/' . $relative;
    }

    // --- Template directives (called as $this->... inside templates) --------

    /**
     * @param array<string,mixed> $data
     */
    public function layout(string $name, array $data = []): void
    {
        $this->layoutName = $name;
        $this->layoutData = $data;
    }

    public function section(string $name): void
    {
        $this->sectionStack[] = $name;
        ob_start();
    }

    public function endSection(): void
    {
        $name = array_pop($this->sectionStack);
        if ($name === null) {
            throw new RuntimeException('endSection() called without a matching section().');
        }
        $this->sections[$name] = (string) ob_get_clean();
    }

    public function yield(string $name, string $default = ''): string
    {
        return $this->sections[$name] ?? $default;
    }

    public function hasSection(string $name): bool
    {
        return isset($this->sections[$name]);
    }

    /**
     * Render a partial template and return its output.
     *
     * @param array<string,mixed> $data
     */
    public function partial(string $name, array $data = []): string
    {
        return $this->renderRaw($name, array_merge($this->shared, $data));
    }

    public function e(?string $value): string
    {
        $value = (string) $value;
        // Strip terminal control noise that can leak into saved data (e.g. a
        // WHMCS client field pasted from a terminal): ANSI/CSI escape sequences
        // and bracketed-paste markers like "[200~" / "[201~" (with or without
        // the leading ESC byte). These otherwise render as literal text on the
        // checkout pages.
        $value = preg_replace('/\x1b\[[0-9;?]*[ -\/]*[@-~]/', '', $value);
        $value = str_replace(["\x1b", '[200~', '[201~'], '', $value);

        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
