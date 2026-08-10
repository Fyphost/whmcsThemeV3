<?php

declare(strict_types=1);

namespace DedicatedCart\WHMCS;

use RuntimeException;
use Throwable;
use WHMCS\Database\Capsule;

use function DedicatedCart\Support\logger;

/**
 * Creates a complete WHMCS order from a calculated cart, writing directly to
 * the WHMCS schema inside a single transaction:
 *
 *   tblorders             -> the order record
 *   tblhosting            -> one service per cart item (status Pending)
 *   tblhostingconfigoptions -> selected configurable options per service
 *   tblinvoices           -> a single invoice for the whole order
 *   tblinvoiceitems       -> line items (hosting, setup, config options, promo)
 *
 * After persistence it fires the native WHMCS hooks (AfterShoppingCartCheckout,
 * InvoiceCreation) so all existing automation - plus our custom hooks - run as
 * if the order came from the stock order form. No API calls are made.
 *
 * The $cart argument is the structure produced by Cart\CartManager::summary().
 */
final class OrderService
{
    /**
     * @param array<string,mixed> $cart
     * @param array<string,mixed> $meta  Extra context (ip, gateway, notes).
     * @return array{order_id:int,invoice_id:int,order_num:string,total:float}
     */
    public function createOrder(int $clientId, array $cart, string $gateway, array $meta = []): array
    {
        if (empty($cart['items'])) {
            throw new RuntimeException('Cannot create an order from an empty cart.');
        }

        $now = date('Y-m-d H:i:s');
        $today = date('Y-m-d');
        $ip = (string) ($meta['ip'] ?? '');
        $currencyId = (int) ($cart['currency']['id'] ?? 1);

        try {
            Capsule::connection()->beginTransaction();

            // Keep the WHMCS client's account currency in sync with the order
            // currency. WHMCS renders invoices AND their emails in the client's
            // currency, so without this an INR-account client checking out in
            // USD would receive an invoice/email labelled "INR" for a USD order.
            if ($currencyId > 0) {
                Capsule::table('tblclients')
                    ->where('id', $clientId)
                    ->where('currency', '!=', $currencyId)
                    ->update(['currency' => $currencyId]);
            }

            $orderNum = $this->generateOrderNumber();
            $promo = $cart['promo'] ?? null;

            $orderId = (int) Capsule::table('tblorders')->insertGetId([
                'ordernum'      => $orderNum,
                'userid'        => $clientId,
                'contactid'     => 0,
                'requestor_id'  => 0,
                'date'          => $now,
                'nameservers'   => '',
                'transfersecret' => '',
                'renewals'      => '',
                'promocode'     => $promo['code'] ?? '',
                'promotype'     => $promo['type'] ?? '',
                'promovalue'    => isset($promo['value']) ? (string) $promo['value'] : '',
                'orderdata'     => json_encode(['source' => 'dedicated-cart']),
                'amount'        => (float) $cart['total'],
                'paymentmethod' => $gateway,
                'invoiceid'     => 0,
                'status'        => 'Pending',
                'ipaddress'     => $ip,
                'notes'         => (string) ($meta['notes'] ?? ''),
            ]);

            $serviceIds = [];
            $invoiceItems = [];

            foreach ($cart['items'] as $item) {
                $serviceId = $this->createService($clientId, $orderId, $item, $gateway, $today);
                $serviceIds[] = $serviceId;

                $invoiceItems = array_merge(
                    $invoiceItems,
                    $this->buildInvoiceItemsForService($clientId, $serviceId, $item)
                );
            }

            $invoiceId = $this->createInvoice($clientId, $cart, $gateway, $invoiceItems, $today);

            Capsule::table('tblorders')->where('id', $orderId)->update(['invoiceid' => $invoiceId]);

            // Persist promo usage count if a promotion was applied.
            if (!empty($promo['id'])) {
                Capsule::table('tblpromotions')->where('id', (int) $promo['id'])->increment('uses');
            }

            Capsule::connection()->commit();
        } catch (Throwable $e) {
            Capsule::connection()->rollBack();
            logger('Order creation failed', ['error' => $e->getMessage(), 'client' => $clientId], 'error');
            throw new RuntimeException('Failed to create order: ' . $e->getMessage(), 0, $e);
        }

        $this->fireHooks($orderId, $invoiceId, $serviceIds, $clientId);

        return [
            'order_id'   => $orderId,
            'invoice_id' => $invoiceId,
            'order_num'  => $orderNum,
            'total'      => (float) $cart['total'],
            'service_id' => (int) ($serviceIds[0] ?? 0),
        ];
    }

    /**
     * @param array<string,mixed> $item
     */
    private function createService(int $clientId, int $orderId, array $item, string $gateway, string $today): int
    {
        $cycleKey = (string) ($item['billing_cycle'] ?? 'monthly');
        $cycleWhmcs = (string) ($item['billing_cycle_whmcs'] ?? 'Monthly');
        $months = (int) ($item['billing_months'] ?? 1);

        $recurring = (float) ($item['recurring'] ?? 0);
        $setup = (float) ($item['setup'] ?? 0);
        $configRecurring = (float) ($item['config_recurring'] ?? 0);
        $configSetup = (float) ($item['config_setup'] ?? 0);

        $firstPayment = $recurring + $setup + $configRecurring + $configSetup;
        $recurringTotal = $recurring + $configRecurring;

        $nextDue = date('Y-m-d', strtotime($today . ' +' . max(1, $months) . ' months'));

        $serviceId = (int) Capsule::table('tblhosting')->insertGetId([
            'userid'             => $clientId,
            'orderid'            => $orderId,
            'packageid'          => (int) $item['product_id'],
            'server'             => 0,
            'regdate'            => $today,
            'domain'             => (string) ($item['domain'] ?? ''),
            'paymentmethod'      => $gateway,
            'firstpaymentamount' => $firstPayment,
            'amount'             => $recurringTotal,
            'billingcycle'       => $cycleWhmcs,
            'nextduedate'        => $nextDue,
            'nextinvoicedate'    => $nextDue,
            'domainstatus'       => 'Pending',
            'dedicatedip'        => '',
            'assignedips'        => '',
            'notes'              => '',
        ]);

        // Selected configurable options.
        foreach (($item['config_options'] ?? []) as $config) {
            Capsule::table('tblhostingconfigoptions')->insert([
                'relid'    => $serviceId,
                'configid' => (int) $config['configid'],
                'optionid' => (int) ($config['optionid'] ?? 0),
                'qty'      => (int) ($config['qty'] ?? 1),
            ]);
        }

        return $serviceId;
    }

    /**
     * @param array<string,mixed> $item
     * @return array<int,array<string,mixed>>
     */
    private function buildInvoiceItemsForService(int $clientId, int $serviceId, array $item): array
    {
        $items = [];
        $taxed = (int) ($item['taxed'] ?? 1);

        $recurring = (float) ($item['recurring'] ?? 0);
        $setup = (float) ($item['setup'] ?? 0);

        $cycleLabel = (string) ($item['billing_cycle_label'] ?? 'Monthly');
        $description = (string) $item['name'] . ' - ' . $cycleLabel;
        if (!empty($item['domain'])) {
            $description .= ' (' . $item['domain'] . ')';
        }

        $items[] = [
            'type'        => 'Hosting',
            'relid'       => $serviceId,
            'description' => $description,
            'amount'      => $recurring,
            'taxed'       => $taxed,
        ];

        if ($setup > 0) {
            $items[] = [
                'type'        => 'Setup',
                'relid'       => $serviceId,
                'description' => $item['name'] . ' - Setup Fee',
                'amount'      => $setup,
                'taxed'       => $taxed,
            ];
        }

        foreach (($item['config_options'] ?? []) as $config) {
            $recur = (float) ($config['recurring'] ?? 0);
            $configSetup = (float) ($config['setup'] ?? 0);
            if ($recur != 0.0) {
                $items[] = [
                    'type'        => 'Hosting',
                    'relid'       => $serviceId,
                    'description' => '   ' . ($config['group'] ?? '') . ' ' . ($config['name'] ?? ''),
                    'amount'      => $recur,
                    'taxed'       => $taxed,
                ];
            }
            if ($configSetup > 0) {
                $items[] = [
                    'type'        => 'Setup',
                    'relid'       => $serviceId,
                    'description' => '   ' . ($config['name'] ?? '') . ' - Setup',
                    'amount'      => $configSetup,
                    'taxed'       => $taxed,
                ];
            }
        }

        // Domain registration line (free = 0.00; paid = the registration price).
        $domainName = (string) ($item['domain'] ?? '');
        if ($domainName !== '') {
            $domainPrice = (float) ($item['domain_price'] ?? 0);
            $isFree = !empty($item['domain_is_free']) || $domainPrice <= 0;
            $items[] = [
                'type'        => 'DomainRegister',
                'relid'       => 0,
                'description' => 'Domain Registration - ' . $domainName . ' (1 Year)' . ($isFree ? ' - FREE' : ''),
                'amount'      => $isFree ? 0.0 : round($domainPrice, 2),
                'taxed'       => $taxed,
            ];
        }

        return $items;
    }

    /**
     * @param array<string,mixed> $cart
     * @param array<int,array<string,mixed>> $lineItems
     */
    private function createInvoice(int $clientId, array $cart, string $gateway, array $lineItems, string $today): int
    {
        $dueDate = $today;
        $tax = (float) ($cart['tax_amount'] ?? 0);
        $tax2 = (float) ($cart['tax2_amount'] ?? 0);
        $taxRate = (float) ($cart['tax_rate'] ?? 0);
        $taxRate2 = (float) ($cart['tax2_rate'] ?? 0);
        $subtotal = (float) ($cart['subtotal'] ?? 0);
        $total = (float) ($cart['total'] ?? 0);

        $invoiceId = (int) Capsule::table('tblinvoices')->insertGetId([
            'userid'        => $clientId,
            'invoicenum'    => '',
            'date'          => $today,
            'duedate'       => $dueDate,
            'datepaid'      => '0000-00-00 00:00:00',
            'subtotal'      => $subtotal,
            'credit'        => 0,
            'tax'           => $tax,
            'tax2'          => $tax2,
            'total'         => $total,
            'taxrate'       => $taxRate,
            'taxrate2'      => $taxRate2,
            'status'        => 'Unpaid',
            'paymentmethod' => $gateway,
            'notes'         => '',
        ]);

        foreach ($lineItems as $line) {
            Capsule::table('tblinvoiceitems')->insert([
                'invoiceid'     => $invoiceId,
                'userid'        => $clientId,
                'type'          => (string) $line['type'],
                'relid'         => (int) $line['relid'],
                'description'   => (string) $line['description'],
                'amount'        => (float) $line['amount'],
                'taxed'         => (int) ($line['taxed'] ?? 1),
                'duedate'       => $dueDate,
                'paymentmethod' => $gateway,
                'notes'         => '',
            ]);
        }

        // Promotional discount as a negative, non-taxed line item.
        $discount = (float) ($cart['discount_amount'] ?? 0);
        if ($discount > 0) {
            Capsule::table('tblinvoiceitems')->insert([
                'invoiceid'     => $invoiceId,
                'userid'        => $clientId,
                'type'          => 'PromoHosting',
                'relid'         => 0,
                'description'   => 'Promotional Discount (' . ($cart['promo']['code'] ?? '') . ')',
                'amount'        => -1 * $discount,
                'taxed'         => 0,
                'duedate'       => $dueDate,
                'paymentmethod' => $gateway,
                'notes'         => '',
            ]);
        }

        return $invoiceId;
    }

    /**
     * Unique numeric order number (mirrors WHMCS style).
     */
    private function generateOrderNumber(): string
    {
        do {
            $num = date('ymd') . str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
            $exists = Capsule::table('tblorders')->where('ordernum', $num)->exists();
        } while ($exists);

        return $num;
    }

    /**
     * Mark an order/invoice as paid after a confirmed gateway callback, then
     * fire the native InvoicePaid + OrderPaid hooks so provisioning runs.
     */
    public function markOrderPaid(int $invoiceId, string $transactionId, float $amount, string $gateway, float $fees = 0.0): void
    {
        $now = date('Y-m-d H:i:s');

        try {
            Capsule::connection()->beginTransaction();

            $invoice = Capsule::table('tblinvoices')->where('id', $invoiceId)->first();
            if (!$invoice) {
                throw new RuntimeException("Invoice {$invoiceId} not found.");
            }

            if ($invoice->status !== 'Paid') {
                Capsule::table('tblinvoices')->where('id', $invoiceId)->update([
                    'status'   => 'Paid',
                    'datepaid' => $now,
                ]);

                Capsule::table('tblaccounts')->insert([
                    'userid'      => (int) $invoice->userid,
                    'currency'    => $this->clientCurrency((int) $invoice->userid),
                    'gateway'     => $gateway,
                    'date'        => $now,
                    'description' => 'Invoice Payment',
                    'amountin'    => $amount,
                    'fees'        => $fees,
                    'amountout'   => 0,
                    'rate'        => 1.0,
                    'transid'     => $transactionId,
                    'invoiceid'   => $invoiceId,
                ]);
            }

            // Move related orders to Active so WHMCS automation can provision.
            Capsule::table('tblorders')->where('invoiceid', $invoiceId)->update(['status' => 'Active']);

            Capsule::connection()->commit();
        } catch (Throwable $e) {
            Capsule::connection()->rollBack();
            logger('markOrderPaid failed', ['error' => $e->getMessage(), 'invoice' => $invoiceId], 'error');
            throw $e;
        }

        if (function_exists('run_hook')) {
            try {
                run_hook('InvoicePaid', ['invoiceid' => $invoiceId]);
                run_hook('AddInvoicePayment', ['invoiceid' => $invoiceId, 'transid' => $transactionId]);
            } catch (Throwable $e) {
                logger('InvoicePaid hook failed', ['error' => $e->getMessage()], 'error');
            }
        }

        // Send the WHMCS payment-confirmation email to the client.
        if (function_exists('sendMessage')) {
            try {
                sendMessage('Invoice Payment Confirmation', $invoiceId);
            } catch (Throwable $e) {
                logger('Payment confirmation email failed', ['error' => $e->getMessage(), 'invoice' => $invoiceId], 'error');
            }
        }
    }

    private function clientCurrency(int $clientId): int
    {
        try {
            $client = Capsule::table('tblclients')->where('id', $clientId)->first();
            return $client ? (int) $client->currency : 1;
        } catch (Throwable $e) {
            return 1;
        }
    }

    /**
     * @param array<int,int> $serviceIds
     */
    private function fireHooks(int $orderId, int $invoiceId, array $serviceIds, int $clientId): void
    {
        if (!function_exists('run_hook')) {
            return;
        }
        try {
            run_hook('InvoiceCreation', ['source' => 'dedicated-cart', 'invoiceid' => $invoiceId, 'status' => 'Unpaid']);
            run_hook('AfterShoppingCartCheckout', [
                'OrderID'    => $orderId,
                'ServiceIDs' => $serviceIds,
                'InvoiceID'  => $invoiceId,
                'UserID'     => $clientId,
                'Source'     => 'dedicated-cart',
            ]);
        } catch (Throwable $e) {
            logger('Order hooks failed', ['error' => $e->getMessage()], 'error');
        }

        // Send the WHMCS transactional emails that the stock order form sends.
        // sendMessage() is the WHMCS core function for template-based emails.
        if (!function_exists('sendMessage')) {
            return;
        }
        try {
            // "New Order" confirmation to the client.
            sendMessage('New Order Confirmation', $orderId);
        } catch (Throwable $e) {
            logger('Order confirmation email failed', ['error' => $e->getMessage(), 'order' => $orderId], 'error');
        }
        try {
            // "Invoice Created" email to the client.
            sendMessage('Invoice Created', $invoiceId);
        } catch (Throwable $e) {
            logger('Invoice created email failed', ['error' => $e->getMessage(), 'invoice' => $invoiceId], 'error');
        }
    }
}
