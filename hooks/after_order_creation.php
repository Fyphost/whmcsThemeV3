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

    $amount = 0.0;
    try {
        $order = $orderId ? Capsule::table('tblorders')->where('id', $orderId)->first() : null;
        $amount = $order ? (float) $order->amount : 0.0;
        if (!$userId && $order) {
            $userId = (int) $order->userid;
        }
    } catch (\Throwable $e) {
        // ignore
    }

    dedicatedcart_log_event('order_created', [
        'order_id'   => $orderId,
        'invoice_id' => $invoiceId,
        'service_ids' => $serviceIds,
        'amount'     => $amount,
        'source'     => $vars['Source'] ?? 'whmcs',
    ], $userId ?: null);

    // Staff notification (uses WHMCS's native admin notification system).
    if (function_exists('sendAdminNotification')) {
        try {
            sendAdminNotification(
                'system',
                'New dedicated server order',
                'Order #' . $orderId . ' was placed (invoice #' . $invoiceId . ', amount ' . number_format($amount, 2) . ').'
            );
        } catch (\Throwable $e) {
            // ignore - notification is best-effort
        }
    }

    if (function_exists('logActivity')) {
        logActivity('Dedicated Cart: order #' . $orderId . ' created for client #' . $userId, $userId);
    }
});
