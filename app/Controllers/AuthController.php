<?php

declare(strict_types=1);

namespace DedicatedCart\Controllers;

use DedicatedCart\Core\Controller;
use DedicatedCart\Core\Request;
use DedicatedCart\Core\Response;
use DedicatedCart\Core\Session;
use DedicatedCart\Core\View;
use DedicatedCart\Models\ActivityLog;
use DedicatedCart\Security\Csrf;
use DedicatedCart\Security\Validator;
use DedicatedCart\WHMCS\Auth;
use DedicatedCart\WHMCS\ClientService;
use Throwable;
use WHMCS\Database\Capsule;

/**
 * Customer authentication: login, registration, password reset and SSO into
 * the WHMCS client area. Reuses WHMCS credentials and the native password
 * reset flow - no separate user store.
 */
final class AuthController extends Controller
{
    public function __construct(
        View $view,
        Session $session,
        Auth $auth,
        Csrf $csrf,
        private ClientService $clients
    ) {
        parent::__construct($view, $session, $auth, $csrf);
    }

    public function showLogin(Request $request): Response
    {
        if ($this->auth->check()) {
            return $this->redirect('cart');
        }
        return $this->render('auth.login', ['title' => 'Sign in']);
    }

    public function login(Request $request): Response
    {
        $email = $request->string('email');
        $password = (string) $request->input('password', '');

        $validator = Validator::make(['email' => $email, 'password' => $password], [
            'email'    => 'required|email',
            'password' => 'required',
        ]);

        if ($validator->fails()) {
            return $this->loginError($request, $validator->firstError() ?? 'Invalid details.');
        }

        if (!$this->auth->login($email, $password)) {
            ActivityLog::record('login_failed', ['email' => $email], null, session_id(), $request->ip());
            return $this->loginError($request, 'The email or password you entered is incorrect.');
        }

        ActivityLog::record('login', ['email' => $email], $this->auth->id(), session_id(), $request->ip());

        $intended = $this->session->get('_intended_url');
        $this->session->forget('_intended_url');
        $redirect = $intended ?: 'cart';

        if ($request->isAjax()) {
            return $this->json(['success' => true, 'redirect' => \DedicatedCart\Support\url($redirect)]);
        }
        $this->withSuccess('Welcome back!');
        return $this->redirect($redirect);
    }

    private function loginError(Request $request, string $message): Response
    {
        if ($request->isAjax()) {
            return $this->json(['success' => false, 'message' => $message], 422);
        }
        $this->session->flashInput($request->all());
        $this->withError($message);
        return $this->redirect('login');
    }

    public function showRegister(Request $request): Response
    {
        if ($this->auth->check()) {
            return $this->redirect('cart');
        }
        return $this->render('auth.register', [
            'title'     => 'Create account',
            'countries' => $this->countries(),
        ]);
    }

    public function register(Request $request): Response
    {
        $data = $request->all();
        $validator = Validator::make($data, [
            'firstname' => 'required|max:60',
            'lastname'  => 'required|max:60',
            'email'     => 'required|email',
            'password'  => 'required|min:8',
            'password2' => 'required|same:password',
            'phonenumber' => 'required|phone',
            'country'   => 'required|max:2',
        ]);

        if ($validator->fails()) {
            return $this->registerError($request, $validator->firstError() ?? 'Please check your details.');
        }

        try {
            $clientId = $this->clients->register([
                'firstname'   => $request->string('firstname'),
                'lastname'    => $request->string('lastname'),
                'email'       => $request->string('email'),
                'password'    => (string) $request->input('password'),
                'companyname' => $request->string('companyname'),
                'phonenumber' => $request->string('phonenumber'),
                'address1'    => $request->string('address1'),
                'city'        => $request->string('city'),
                'state'       => $request->string('state'),
                'postcode'    => $request->string('postcode'),
                'country'     => $request->string('country', 'IN'),
                'ip'          => $request->ip(),
            ]);
        } catch (Throwable $e) {
            return $this->registerError($request, $e->getMessage());
        }

        // Native WHMCS welcome email + ClientAdd hook fire inside register().
        $this->auth->loginById($clientId);
        ActivityLog::record('register', ['client_id' => $clientId], $clientId, session_id(), $request->ip());

        $intended = $this->session->get('_intended_url') ?: 'checkout/billing';
        $this->session->forget('_intended_url');

        if ($request->isAjax()) {
            return $this->json(['success' => true, 'redirect' => \DedicatedCart\Support\url($intended)]);
        }
        $this->withSuccess('Your account has been created.');
        return $this->redirect($intended);
    }

    private function registerError(Request $request, string $message): Response
    {
        if ($request->isAjax()) {
            return $this->json(['success' => false, 'message' => $message], 422);
        }
        $this->session->flashInput($request->all());
        $this->withError($message);
        return $this->redirect('register');
    }

    public function logout(Request $request): Response
    {
        ActivityLog::record('logout', [], $this->auth->id(), session_id(), $request->ip());
        $this->auth->logout();
        $this->withSuccess('You have been signed out.');
        return $this->redirect('/');
    }

    /**
     * Hand off to the native WHMCS password reset page (pwreset.php).
     */
    public function passwordReset(Request $request): Response
    {
        return Response::redirect($this->clients->passwordResetUrl());
    }

    /**
     * SSO: send the authenticated client into the WHMCS client area using a
     * signed AutoAuth URL. Falls back to the plain client area URL.
     */
    public function ssoToWhmcs(Request $request): Response
    {
        $goto = $request->string('goto', '');

        // Diagnostic: /sso/whmcs?debug=1 shows exactly what the cart receives
        // from WHMCS (only the current logged-in client's own data).
        if ($request->string('debug') === '1') {
            return Response::json([
                'authenticated'  => $this->auth->check(),
                'client_id'      => $this->auth->id(),
                'api_configured' => \DedicatedCart\Support\config('whmcs.api_url', '') !== ''
                    && \DedicatedCart\Support\config('whmcs.api_identifier', '') !== ''
                    && \DedicatedCart\Support\config('whmcs.api_secret', '') !== '',
                'local_api_available' => function_exists('localAPI'),
                'api_url'        => \DedicatedCart\Support\config('whmcs.api_url', ''),
                'api_response'   => $this->auth->ssoApiRaw('clientarea:home'),
                'sso_url'        => $this->auth->ssoUrl('clientarea:home'),
            ]);
        }

        // 1) Modern WHMCS SSO (CreateSsoToken) - generates a fresh single-use
        //    token now and 302-redirects to it (so it can't expire/be consumed
        //    before use). Lands on the purchased product when service_id is given.
        $serviceId = $request->int('service_id');
        $url = $serviceId > 0
            ? $this->auth->ssoUrl('clientarea:product_details', ['service_id' => $serviceId])
            : $this->auth->ssoUrl('clientarea:home');

        // Legacy AutoAuth (older WHMCS with AutoAuthKey set).
        if ($url === null) {
            $url = $this->auth->autoAuthUrl($goto !== '' ? $goto : 'clientarea.php');
        }

        if ($url !== null) {
            return Response::redirect($url);
        }

        // SSO failed - show the EXACT reason on screen instead of bouncing to the
        // WHMCS login page (which hides the cause).
        $apiConfigured = \DedicatedCart\Support\config('whmcs.api_url', '') !== ''
            && \DedicatedCart\Support\config('whmcs.api_identifier', '') !== ''
            && \DedicatedCart\Support\config('whmcs.api_secret', '') !== '';
        if (!$apiConfigured) {
            $reason = 'WHMCS API credentials are not configured. Set WHMCS_API_URL, WHMCS_API_IDENTIFIER and WHMCS_API_SECRET in the cart .env, then restart PHP-FPM.';
        } else {
            $raw = $this->auth->ssoApiRaw('clientarea:home');
            $reason = (string) ($raw['_error'] ?? ($raw['message'] ?? 'The WHMCS API did not return a login token.'));
        }
        $clientArea = rtrim((string) \DedicatedCart\Support\config('whmcs.url', ''), '/') . '/clientarea.php';
        $html = '<!doctype html><meta charset="utf-8"><title>Auto-login unavailable</title>'
            . '<div style="font-family:system-ui,Segoe UI,sans-serif;max-width:560px;margin:60px auto;padding:28px;border:1px solid #e5e7eb;border-radius:14px">'
            . '<h2 style="margin:0 0 10px">Auto-login unavailable</h2>'
            . '<p style="color:#475569;line-height:1.5">' . htmlspecialchars($reason, ENT_QUOTES) . '</p>'
            . '<p style="margin-top:18px"><a href="' . htmlspecialchars($clientArea, ENT_QUOTES) . '" style="color:#2563eb;font-weight:600;text-decoration:none">Continue to the client area &rarr;</a></p>'
            . '</div>';
        return Response::make($html, 200);
    }

    /**
     * @return array<string,string> ISO country code => name
     */
    private function countries(): array
    {
        // Common subset; WHMCS accepts any ISO-3166 alpha-2 code.
        $defaults = [
            'IN' => 'India', 'US' => 'United States', 'GB' => 'United Kingdom', 'CA' => 'Canada',
            'AU' => 'Australia', 'DE' => 'Germany', 'FR' => 'France', 'SG' => 'Singapore',
            'AE' => 'United Arab Emirates', 'NL' => 'Netherlands', 'JP' => 'Japan', 'BR' => 'Brazil',
        ];
        try {
            // Use the client's most common countries from WHMCS if present.
            $rows = Capsule::table('tblclients')
                ->select('country')
                ->whereNotNull('country')->where('country', '!=', '')
                ->groupBy('country')->orderByRaw('COUNT(*) DESC')->limit(20)->pluck('country');
            foreach ($rows as $code) {
                $code = strtoupper((string) $code);
                if (!isset($defaults[$code])) {
                    $defaults[$code] = $code;
                }
            }
        } catch (Throwable $e) {
            // ignore
        }
        asort($defaults);
        return $defaults;
    }
}
