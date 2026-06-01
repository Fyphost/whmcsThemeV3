<?php

/**
 * Hook: Invoice Paid
 *
 * Fires on InvoicePaid. WHMCS itself handles provisioning of paid orders; here
 * we update our custom logs and mark the matching custom_cart as converted so
 * it is excluded from abandoned-cart recovery. Revenue is recorded for the
 * admin analytics dashboard.
 */

declare(strict_types=1);

use WHMCS\Database\Capsule;

require_once __DIR__ . '/dedicatedcart_helpers.php';

add_hook('InvoicePaid', 1, function (array $vars): void {
    $invoiceId = (int) ($vars['invoiceid'] ?? 0);
    if ($invoiceId <= 0) {
        return;
    }

    $clientId = 0;
    $total = 0.0;
    try {
        $invoice = Capsule::table('tblinvoices')->where('id', $invoiceId)->first();
        if ($invoice) {
            $clientId = (int) $invoice->userid;
            $total = (float) $invoice->total;
        }

        // Mark related custom cart converted (defensive - usually already done).
        Capsule::table('tblorders')->where('invoiceid', $invoiceId)->get()->each(function ($order) {
            if (Capsule::schema()->hasTable('custom_cart')) {
                Capsule::table('custom_cart')->where('order_id', $order->id)->update(['status' => 'converted']);
            }
        });
    } catch (\Throwable $e) {
        // ignore
    }

    dedicatedcart_log_event('invoice_paid', [
        'invoice_id' => $invoiceId,
        'amount'     => $total,
    ], $clientId ?: null);

    if (function_exists('logActivity')) {
        logActivity('Dedicated Cart: invoice #' . $invoiceId . ' paid - provisioning triggered.', $clientId);
    }
});
