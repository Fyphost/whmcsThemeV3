<?php

declare(strict_types=1);

namespace DedicatedCart\Controllers\Admin;

use DedicatedCart\Core\Controller;
use DedicatedCart\Core\Request;
use DedicatedCart\Core\Response;
use DedicatedCart\Core\Session;
use DedicatedCart\Core\View;
use DedicatedCart\Security\Csrf;
use DedicatedCart\Security\Validator;
use DedicatedCart\WHMCS\Auth;
use Throwable;
use WHMCS\Database\Capsule;

use function DedicatedCart\Support\config;

/**
 * Admin authentication. Validates against the WHMCS tbladmins table (bcrypt)
 * and an allow-list of usernames from configuration.
 */
final class AdminAuthController extends Controller
{
    public function __construct(View $view, Session $session, Auth $auth, Csrf $csrf)
    {
        parent::__construct($view, $session, $auth, $csrf);
    }

    public function showLogin(Request $request): Response
    {
        if ($this->session->get('admin_id')) {
            return $this->redirect('admin');
        }
        return Response::make($this->view->render('admin.login', [
            'title'      => 'Admin sign in',
            'csrf_token' => $this->csrf->token(),
            'flash_error' => $this->session->getFlash('error'),
        ]));
    }

    public function login(Request $request): Response
    {
        $username = $request->string('username');
        $password = (string) $request->input('password', '');

        $validator = Validator::make(['username' => $username, 'password' => $password], [
            'username' => 'required',
            'password' => 'required',
        ]);
        if ($validator->fails()) {
            $this->withError('Enter your admin username and password.');
            return $this->redirect('admin/login');
        }

        $allowed = (array) config('admin.allowed_users', []);
        if ($allowed !== [] && !in_array($username, $allowed, true)) {
            $this->withError('This admin account is not permitted to access the cart dashboard.');
            return $this->redirect('admin/login');
        }

        try {
            $admin = Capsule::table('tbladmins')->where('username', $username)->first();
        } catch (Throwable $e) {
            $admin = null;
        }

        if (!$admin || !password_verify($password, (string) $admin->password)) {
            $this->withError('Invalid admin credentials.');
            return $this->redirect('admin/login');
        }

        if (isset($admin->disabled) && (int) $admin->disabled === 1) {
            $this->withError('This admin account is disabled.');
            return $this->redirect('admin/login');
        }

        $this->session->regenerate();
        $this->session->set('admin_id', (int) $admin->id);
        $this->session->set('admin_username', (string) $admin->username);

        $intended = $this->session->get('_admin_intended') ?: 'admin';
        $this->session->forget('_admin_intended');
        return $this->redirect($intended);
    }

    public function logout(Request $request): Response
    {
        $this->session->forget('admin_id');
        $this->session->forget('admin_username');
        $this->withSuccess('Signed out of the admin dashboard.');
        return $this->redirect('admin/login');
    }
}
