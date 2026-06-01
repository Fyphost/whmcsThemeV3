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
 * Admin analytics: revenue, conversion rate, AOV + recent activity feed.
 */
final class AnalyticsController extends AdminController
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
        $days = max(7, min(365, $request->int('days', 30)));
        $stats = $this->analytics->overview($days);

        $activity = [];
        $topEvents = [];
        try {
            $activity = Capsule::table('custom_activity_logs')
                ->orderBy('id', 'desc')->limit(40)
                ->get()->map(fn ($r) => (array) $r)->all();

            $topEvents = Capsule::table('custom_activity_logs')
                ->selectRaw('event_type, COUNT(*) as c')
                ->where('created_at', '>=', date('Y-m-d 00:00:00', strtotime("-{$days} days")))
                ->groupBy('event_type')->orderByRaw('c DESC')->limit(10)
                ->get()->map(fn ($r) => (array) $r)->all();
        } catch (Throwable $e) {
            // ignore
        }

        return $this->adminView('admin.analytics', [
            'title'     => 'Analytics',
            'active'    => 'analytics',
            'days'      => $days,
            'stats'     => $stats,
            'activity'  => $activity,
            'topEvents' => $topEvents,
        ]);
    }
}
