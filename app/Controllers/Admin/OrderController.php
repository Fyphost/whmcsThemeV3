<?php

declare(strict_types=1);

namespace DedicatedCart\Controllers\Admin;

use DedicatedCart\Core\Request;
use DedicatedCart\Core\Response;
use Throwable;
use WHMCS\Database\Capsule;

/**
 * Admin order management - list (with status filter) + detail.
 */
final class OrderController extends AdminController
{
    public function index(Request $request): Response
    {
        $filter = $request->string('status', 'all');
        $search = $request->string('q');
        $page = max(1, $request->int('page', 1));
        $perPage = 25;

        $orders = [];
        $total = 0;
        try {
            $query = Capsule::table('tblorders as o')
                ->leftJoin('tblclients as c', 'c.id', '=', 'o.userid')
                ->select('o.id', 'o.ordernum', 'o.amount', 'o.status', 'o.date', 'o.paymentmethod', 'o.invoiceid', 'c.firstname', 'c.lastname', 'c.email');

            $statusMap = [
                'pending' => ['Pending'],
                'active'  => ['Active'],
                'failed'  => ['Fraud', 'Cancelled'],
            ];
            if (isset($statusMap[$filter])) {
                $query->whereIn('o.status', $statusMap[$filter]);
            }
            if ($search !== '') {
                $like = '%' . $search . '%';
                $query->where(function ($q) use ($like) {
                    $q->where('o.ordernum', 'like', $like)
                      ->orWhere('c.email', 'like', $like)
                      ->orWhere('c.lastname', 'like', $like);
                });
            }

            $total = (int) (clone $query)->count();
            $orders = $query->orderBy('o.date', 'desc')
                ->forPage($page, $perPage)
                ->get()
                ->map(fn ($o) => (array) $o)
                ->all();
        } catch (Throwable $e) {
            // ignore
        }

        return $this->adminView('admin.orders.index', [
            'title'    => 'Orders',
            'active'   => 'orders',
            'orders'   => $orders,
            'filter'   => $filter,
            'search'   => $search,
            'page'     => $page,
            'perPage'  => $perPage,
            'total'    => $total,
        ]);
    }

    public function show(Request $request, array $params): Response
    {
        $orderId = (int) ($params['id'] ?? 0);
        $order = null;
        $client = null;
        $services = [];
        $invoice = null;

        try {
            $order = Capsule::table('tblorders')->where('id', $orderId)->first();
            if ($order) {
                $client = Capsule::table('tblclients')->where('id', $order->userid)->first();
                $services = Capsule::table('tblhosting as h')
                    ->leftJoin('tblproducts as p', 'p.id', '=', 'h.packageid')
                    ->where('h.orderid', $orderId)
                    ->get(['h.id', 'h.domain', 'h.amount', 'h.billingcycle', 'h.nextduedate', 'h.status', 'p.name as product'])
                    ->map(fn ($s) => (array) $s)
                    ->all();
                if ($order->invoiceid) {
                    $invoice = Capsule::table('tblinvoices')->where('id', $order->invoiceid)->first();
                }
            }
        } catch (Throwable $e) {
            // ignore
        }

        if (!$order) {
            return $this->adminView('admin.orders.index', [
                'title' => 'Orders', 'active' => 'orders', 'orders' => [],
                'filter' => 'all', 'search' => '', 'page' => 1, 'perPage' => 25, 'total' => 0,
            ], 404);
        }

        return $this->adminView('admin.orders.show', [
            'title'    => 'Order #' . $order->ordernum,
            'active'   => 'orders',
            'order'    => (array) $order,
            'client'   => $client ? (array) $client : null,
            'services' => $services,
            'invoice'  => $invoice ? (array) $invoice : null,
        ]);
    }
}
