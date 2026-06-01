<?php

declare(strict_types=1);

namespace DedicatedCart\Core;

use DedicatedCart\Security\Csrf;
use DedicatedCart\WHMCS\Auth;

/**
 * Base controller providing view rendering, redirects and JSON helpers.
 */
abstract class Controller
{
    public function __construct(
        protected View $view,
        protected Session $session,
        protected Auth $auth,
        protected Csrf $csrf
    ) {
    }

    /**
     * Render a view into an HTML response, injecting shared globals.
     *
     * @param array<string,mixed> $data
     */
    protected function render(string $name, array $data = [], int $status = 200): Response
    {
        $this->view->share('csrf_token', $this->csrf->token());
        $this->view->share('auth', $this->auth);
        $this->view->share('flash_success', $this->session->getFlash('success'));
        $this->view->share('flash_error', $this->session->getFlash('error'));
        $this->view->share('current_client', $this->auth->client());

        return Response::make($this->view->render($name, $data), $status);
    }

    /**
     * @param mixed $data
     */
    protected function json($data, int $status = 200): Response
    {
        return Response::json($data, $status);
    }

    protected function redirect(string $path): Response
    {
        $url = str_starts_with($path, 'http') ? $path : \DedicatedCart\Support\url($path);
        return Response::redirect($url);
    }

    protected function back(Request $request): Response
    {
        $referer = $request->header('Referer');
        return Response::redirect($referer ?: \DedicatedCart\Support\url('/'));
    }

    protected function withSuccess(string $message): void
    {
        $this->session->flash('success', $message);
    }

    protected function withError(string $message): void
    {
        $this->session->flash('error', $message);
    }
}
