<?php

declare(strict_types=1);

namespace DedicatedCart\Controllers\Admin;

use DedicatedCart\Core\Request;
use DedicatedCart\Core\Response;
use Throwable;
use WHMCS\Database\Capsule;

/**
 * Admin abandoned-cart tracking + manual recovery email triggering.
 */
final class AbandonedCartController extends AdminController
{
    public function index(Request $request): Response
    {
        $carts = [];
        try {
            $carts = Capsule::table('custom_cart as c')
                ->leftJoin('custom_cart_recovery as r', 'r.cart_id', '=', 'c.id')
                ->leftJoin('tblclients as cl', 'cl.id', '=', 'c.client_id')
                ->where('c.status', 'abandoned')
                ->orderBy('c.last_activity', 'desc')
                ->limit(100)
                ->get([
                    'c.id', 'c.email', 'c.cart_total', 'c.item_count', 'c.last_activity', 'c.status',
                    'r.email_sent', 'r.last_sent', 'r.recovery_token', 'r.recovered_at',
                    'cl.firstname', 'cl.lastname',
                ])
                ->map(fn ($r) => (array) $r)
                ->all();
        } catch (Throwable $e) {
            // ignore
        }

        $stats = [
            'abandoned' => 0,
            'recovered' => 0,
            'reminders' => 0,
        ];
        try {
            $stats['abandoned'] = (int) Capsule::table('custom_cart')->where('status', 'abandoned')->count();
            $stats['recovered'] = (int) Capsule::table('custom_cart')->where('status', 'recovered')->count();
            $stats['reminders'] = (int) Capsule::table('custom_cart_recovery')->sum('email_sent');
        } catch (Throwable $e) {
            // ignore
        }

        return $this->adminView('admin.abandoned', [
            'title'  => 'Abandoned Carts',
            'active' => 'abandoned',
            'carts'  => $carts,
            'stats'  => $stats,
        ]);
    }

    /**
     * Manually send (or re-send) a recovery email for one cart.
     */
    public function sendRecovery(Request $request, array $params): Response
    {
        $cartId = (int) ($params['id'] ?? 0);

        try {
            $service = new \DedicatedCart\Cart\AbandonedCartService();
            // Reset the gap so the next process() pass picks it up immediately,
            // then run a process cycle.
            Capsule::table('custom_cart_recovery')->where('cart_id', $cartId)->update(['last_sent' => null]);
            $result = $service->process();
            $this->withSuccess('Recovery processing triggered. Reminders sent: ' . $result['reminders_sent']);
        } catch (Throwable $e) {
            $this->withError('Could not send recovery email: ' . $e->getMessage());
        }

        return $this->redirect('admin/abandoned');
    }
}
