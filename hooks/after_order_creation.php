<?php

/**
 * Hook: After Order Creation
 *
 * Fires on AfterShoppingCartCheckout (raised by both the stock WHMCS order form
 * and the Dedicated Cart's OrderService). Sends staff notifications and stores
 * conversion analytics in custom_activity_logs.
 */

declare(strict_types=1);

use WHMCS\Database\Capsule;

require_once __DIR__ . '/dedicatedcart_helpers.php';

add_hook('AfterShoppingCartCheckout', 1, function (array $vars): void {
    $orderId = (int) ($vars['OrderID'] ?? 0);
    $invoiceId = (int) ($vars['InvoiceID'] ?? 0);
    $userId = (int) ($vars['UserID'] ?? 0);
    $serviceIds = $vars['ServiceIDs'] ?? [];
    $domainIds = $vars['DomainIDs'] ?? [];

    $amount = 0.0;
    $domains = [];
    try {
        $order = $orderId ? Capsule::table('tblorders')->where('id', $orderId)->first() : null;
        $amount = $order ? (float) $order->amount : 0.0;
        if (!$userId && $order) {
            $userId = (int) $order->userid;
        }

        // Per-domain registration settings (period, nameservers, privacy,
        // registrant choice) are stored on the order by the cart's OrderService.
        if ($order && !empty($order->orderdata)) {
            $decoded = json_decode((string) $order->orderdata, true);
            if (is_array($decoded) && !empty($decoded['domains'])) {
                $domains = $decoded['domains'];
            }
        }
    } catch (\Throwable $e) {
        // ignore
    }

    dedicatedcart_log_event('order_created', [
        'order_id'   => $orderId,
        'invoice_id' => $invoiceId,
        'service_ids' => $serviceIds,
        'domain_ids' => $domainIds,
        'domains'    => $domains,
        'amount'     => $amount,
        'source'     => $vars['Source'] ?? 'whmcs',
    ], $userId ?: null);

    // Staff notification (uses WHMCS's native admin notification system).
    if (function_exists('sendAdminNotification')) {
        try {
            $what = [];
            if (is_array($serviceIds) && $serviceIds !== []) {
                $what[] = count($serviceIds) . ' service(s)';
            }
            if (is_array($domainIds) && $domainIds !== []) {
                $what[] = count($domainIds) . ' domain(s)';
            }

            sendAdminNotification(
                'system',
                'New order from the cart',
                'Order #' . $orderId . ' was placed'
                    . ($what !== [] ? ' with ' . implode(' and ', $what) : '')
                    . ' (invoice #' . $invoiceId . ', amount ' . number_format($amount, 2) . ').'
            );
        } catch (\Throwable $e) {
            // ignore - notification is best-effort
        }
    }

    if (function_exists('logActivity')) {
        logActivity('Dedicated Cart: order #' . $orderId . ' created for client #' . $userId, $userId);
    }
});
