<?php

declare(strict_types=1);

namespace DedicatedCart\Controllers\Admin;

use DedicatedCart\Core\Controller;
use DedicatedCart\Core\Response;

/**
 * Base controller for the admin area. Provides a render helper that injects the
 * shared admin layout globals (current admin, csrf token, flash messages).
 */
abstract class AdminController extends Controller
{
    /**
     * @param array<string,mixed> $data
     */
    protected function adminView(string $name, array $data, int $status = 200): Response
    {
        $this->view->share('csrf_token', $this->csrf->token());
        $this->view->share('admin_username', $this->session->get('admin_username'));
        $this->view->share('flash_success', $this->session->getFlash('success'));
        $this->view->share('flash_error', $this->session->getFlash('error'));
        return Response::make($this->view->render($name, $data), $status);
    }
}
