<?php

/**
 * Hook: Service Creation
 *
 * Fires after a server module's create function runs (AfterModuleCreate) and
 * when an order is accepted (AcceptOrder). Logs the provisioning status so the
 * admin dashboard can surface it.
 */

declare(strict_types=1);

use WHMCS\Database\Capsule;

require_once __DIR__ . '/dedicatedcart_helpers.php';

add_hook('AfterModuleCreate', 1, function (array $vars): void {
    $serviceId = (int) ($vars['serviceid'] ?? ($vars['params']['serviceid'] ?? 0));

    $clientId = 0;
    $domain = '';
    try {
        if ($serviceId) {
            $service = Capsule::table('tblhosting')->where('id', $serviceId)->first();
            if ($service) {
                $clientId = (int) $service->userid;
                $domain = (string) $service->domain;
            }
        }
    } catch (\Throwable $e) {
        // ignore
    }

    dedicatedcart_log_event('service_provisioned', [
        'service_id' => $serviceId,
        'domain'     => $domain,
        'product'    => $vars['producttype'] ?? ($vars['params']['producttype'] ?? ''),
        'status'     => 'created',
    ], $clientId ?: null);
});

add_hook('AcceptOrder', 1, function (array $vars): void {
    dedicatedcart_log_event('order_accepted', [
        'order_id' => (int) ($vars['orderid'] ?? 0),
    ]);
});
