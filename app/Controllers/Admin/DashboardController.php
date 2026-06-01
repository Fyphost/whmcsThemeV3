<?php

declare(strict_types=1);

namespace DedicatedCart\Controllers\Admin;

use DedicatedCart\Admin\AnalyticsService;
use DedicatedCart\Core\Request;
use DedicatedCart\Core\Response;
use DedicatedCart\Core\Session;
use DedicatedCart\Core\View;
use DedicatedCart\Security\Csrf;
use DedicatedCart\WHMCS\Auth;
use Throwable;
use WHMCS\Database\Capsule;

/**
 * Admin overview dashboard.
 */
final class DashboardController extends AdminController
{
    public function __construct(
        View $view,
        Session $session,
        Auth $auth,
        Csrf $csrf,
        private AnalyticsService $analytics
    ) {
        parent::__construct($view, $session, $auth, $csrf);
    }

    public function index(Request $request): Response
    {
        $stats = $this->analytics->overview(30);

        $recentOrders = [];
        try {
            $recentOrders = Capsule::table('tblorders as o')
                ->leftJoin('tblclients as c', 'c.id', '=', 'o.userid')
                ->orderBy('o.date', 'desc')
                ->limit(8)
                ->get(['o.id', 'o.ordernum', 'o.amount', 'o.status', 'o.date', 'c.firstname', 'c.lastname'])
                ->map(fn ($o) => (array) $o)
                ->all();
        } catch (Throwable $e) {
            // ignore
        }

        return $this->adminView('admin.dashboard', [
            'title'        => 'Dashboard',
            'active'       => 'dashboard',
            'stats'        => $stats,
            'recentOrders' => $recentOrders,
        ]);
    }
}
