<?php

declare(strict_types=1);

namespace DedicatedCart\Controllers\Admin;

use DedicatedCart\Core\Request;
use DedicatedCart\Core\Response;
use Throwable;
use WHMCS\Database\Capsule;

/**
 * Admin customer browsing / search.
 */
final class CustomerController extends AdminController
{
    public function index(Request $request): Response
    {
        $search = $request->string('q');
        $page = max(1, $request->int('page', 1));
        $perPage = 25;

        $customers = [];
        $total = 0;
        try {
            $query = Capsule::table('tblclients')
                ->select('id', 'firstname', 'lastname', 'email', 'companyname', 'status', 'datecreated', 'country');
            if ($search !== '') {
                $like = '%' . $search . '%';
                $query->where(function ($q) use ($like) {
                    $q->where('email', 'like', $like)
                      ->orWhere('firstname', 'like', $like)
                      ->orWhere('lastname', 'like', $like)
                      ->orWhere('companyname', 'like', $like);
                });
            }
            $total = (int) (clone $query)->count();
            $customers = $query->orderBy('id', 'desc')
                ->forPage($page, $perPage)
                ->get()
                ->map(fn ($c) => (array) $c)
                ->all();
        } catch (Throwable $e) {
            // ignore
        }

        return $this->adminView('admin.customers.index', [
            'title'     => 'Customers',
            'active'    => 'customers',
            'customers' => $customers,
            'search'    => $search,
            'page'      => $page,
            'perPage'   => $perPage,
            'total'     => $total,
        ]);
    }

    public function show(Request $request, array $params): Response
    {
        $clientId = (int) ($params['id'] ?? 0);
        $client = null;
        $services = [];
        $orders = [];
        $invoices = [];

        try {
            $client = Capsule::table('tblclients')->where('id', $clientId)->first();
            if ($client) {
                $services = Capsule::table('tblhosting as h')
                    ->leftJoin('tblproducts as p', 'p.id', '=', 'h.packageid')
                    ->where('h.userid', $clientId)
                    ->orderBy('h.id', 'desc')->limit(50)
                    ->get(['h.id', 'h.domain', 'h.amount', 'h.billingcycle', 'h.status', 'p.name as product'])
                    ->map(fn ($s) => (array) $s)->all();
                $orders = Capsule::table('tblorders')->where('userid', $clientId)
                    ->orderBy('date', 'desc')->limit(50)
                    ->get(['id', 'ordernum', 'amount', 'status', 'date'])
                    ->map(fn ($o) => (array) $o)->all();
                $invoices = Capsule::table('tblinvoices')->where('userid', $clientId)
                    ->orderBy('id', 'desc')->limit(50)
                    ->get(['id', 'total', 'status', 'date', 'duedate'])
                    ->map(fn ($i) => (array) $i)->all();
            }
        } catch (Throwable $e) {
            // ignore
        }

        if (!$client) {
            return $this->adminView('admin.customers.index', [
                'title' => 'Customers', 'active' => 'customers', 'customers' => [],
                'search' => '', 'page' => 1, 'perPage' => 25, 'total' => 0,
            ], 404);
        }

        return $this->adminView('admin.customers.show', [
            'title'    => trim(($client->firstname ?? '') . ' ' . ($client->lastname ?? '')),
            'active'   => 'customers',
            'client'   => (array) $client,
            'services' => $services,
            'orders'   => $orders,
            'invoices' => $invoices,
        ]);
    }
}
