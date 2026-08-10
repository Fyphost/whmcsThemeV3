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
    /** @var array<string,array<int,string>> table => column names (schema cache) */
    private array $columnCache = [];

    public function __construct(private DomainPricingService $domainPricing)
    {
    }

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
            $domainIds = [];
            $invoiceItems = [];
            $domainMeta = [];
            $orderNameservers = [];
            $registrantContactId = 0;

            foreach ($cart['items'] as $item) {
                // Standalone domain registration -> tbldomains, not tblhosting.
                if (($item['type'] ?? 'product') === 'domain') {
                    // A custom registrant contact is created once and shared by
                    // every domain on the order (WHMCS scopes the contact to the
                    // order, not to individual domains).
                    if ($registrantContactId === 0
                        && empty($item['use_billing_contact'])
                        && !empty($item['registrant_contact'])) {
                        $registrantContactId = $this->createRegistrantContact(
                            $clientId,
                            (array) $item['registrant_contact']
                        );
                    }

                    $domainId = $this->createDomain($clientId, $orderId, $item, $gateway, $today);
                    $domainIds[] = $domainId;

                    $invoiceItems = array_merge(
                        $invoiceItems,
                        $this->buildInvoiceItemsForDomain($domainId, $item)
                    );

                    $nameservers = array_values(array_filter((array) ($item['nameservers'] ?? [])));
                    if ($orderNameservers === [] && $nameservers !== []) {
                        $orderNameservers = $nameservers;
                    }

                    $domainMeta[] = [
                        'id'                  => $domainId,
                        'domain'              => (string) ($item['domain'] ?? ''),
                        'registration_period' => (int) ($item['registration_period'] ?? 1),
                        'idprotection'        => !empty($item['id_protection']['requested']),
                        'nameserver_mode'     => (string) ($item['nameserver_mode'] ?? 'default'),
                        'nameservers'         => $nameservers,
                        'use_billing_contact' => !empty($item['use_billing_contact']),
                    ];
                    continue;
                }

                $serviceId = $this->createService($clientId, $orderId, $item, $gateway, $today);
                $serviceIds[] = $serviceId;

                $invoiceItems = array_merge(
                    $invoiceItems,
                    $this->buildInvoiceItemsForService($clientId, $serviceId, $item)
                );
            }

            $invoiceId = $this->createInvoice($clientId, $cart, $gateway, $invoiceItems, $today);

            $orderUpdate = ['invoiceid' => $invoiceId];

            if ($domainMeta !== []) {
                // tblorders.nameservers is a single order-level set in WHMCS, so
                // the custom set is mirrored there for native compatibility while
                // the full per-domain settings live in orderdata (read by hooks).
                if ($orderNameservers !== []) {
                    $orderUpdate['nameservers'] = serialize($this->nameserverMap($orderNameservers));
                }
                if ($registrantContactId > 0) {
                    $orderUpdate['contactid'] = $registrantContactId;
                }
                $orderUpdate['orderdata'] = json_encode(
                    ['source' => 'dedicated-cart', 'domains' => $domainMeta],
                    JSON_UNESCAPED_SLASHES
                );
            }

            Capsule::table('tblorders')->where('id', $orderId)->update($orderUpdate);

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

        $this->fireHooks($orderId, $invoiceId, $serviceIds, $clientId, $domainIds);

        return [
            'order_id'   => $orderId,
            'invoice_id' => $invoiceId,
            'order_num'  => $orderNum,
            'total'      => (float) $cart['total'],
            'service_id' => (int) ($serviceIds[0] ?? 0),
            'service_ids' => $serviceIds,
            'domain_ids' => $domainIds,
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
     * Insert a standalone domain registration (tbldomains).
     *
     * @param array<string,mixed> $item
     */
    private function createDomain(int $clientId, int $orderId, array $item, string $gateway, string $today): int
    {
        $domain = strtolower(trim((string) ($item['domain'] ?? '')));
        if ($domain === '') {
            throw new RuntimeException('Cannot register an empty domain name.');
        }

        $years = max(1, (int) ($item['registration_period'] ?? 1));
        $registration = (float) ($item['recurring'] ?? 0);
        $addons = (float) ($item['config_recurring'] ?? 0);
        $firstPayment = round($registration + $addons, 2);
        // Renewals are billed at the configured renew price for the same term.
        $recurringAmount = round((float) ($item['renewal_amount'] ?? $registration), 2);

        $nextDue = date('Y-m-d', strtotime($today . ' +' . $years . ' years'));

        $payload = [
            'userid'             => $clientId,
            'orderid'            => $orderId,
            'type'               => 'Register',
            'registrationdate'   => $today,
            'domain'             => $domain,
            'firstpaymentamount' => $firstPayment,
            'recurringamount'    => $recurringAmount,
            // WHMCS resolves which registrar module to call from this column, so
            // an empty value leaves the domain stuck in Pending with nothing to
            // hand it to.
            'registrar'          => $this->domainPricing->registrarFor((string) ($item['tld'] ?? '')),
            'registrationperiod' => $years,
            'subscriptionid'     => '',
            'status'             => 'Pending',
            'nextduedate'        => $nextDue,
            'nextinvoicedate'    => $nextDue,
            'additionalnotes'    => '',
            'paymentmethod'      => $gateway,
            'dnsmanagement'      => !empty($item['dns_management']) ? 1 : 0,
            'emailforwarding'    => !empty($item['email_forwarding']) ? 1 : 0,
            'idprotection'       => !empty($item['id_protection']['requested']) ? 1 : 0,
            'donotrenew'         => 0,
            // Premium domains cannot be ordered through the cart (registry
            // pricing is not available to us), so this is always a standard name.
            'is_premium'         => 0,
        ];

        // expirydate is deliberately NOT set: the registrar fills it in once the
        // domain is registered, and writing a zero date would be rejected under
        // MySQL strict mode, rolling back the whole order.

        return (int) Capsule::table('tbldomains')->insertGetId(
            $this->filterColumns('tbldomains', $payload)
        );
    }

    /**
     * Invoice lines for a standalone domain registration.
     *
     * Free WHOIS privacy is noted in the description rather than added as a
     * zero-value line; a chargeable privacy addon gets its own line item.
     *
     * @param array<string,mixed> $item
     * @return array<int,array<string,mixed>>
     */
    private function buildInvoiceItemsForDomain(int $domainId, array $item): array
    {
        $taxed = (int) ($item['taxed'] ?? 1);
        $domain = (string) ($item['domain'] ?? '');
        $periodLabel = (string) ($item['billing_cycle_label'] ?? '1 Year');
        $protection = (array) ($item['id_protection'] ?? []);

        $description = 'Domain Registration - ' . $domain . ' (' . $periodLabel . ')';
        if (!empty($protection['requested']) && !empty($protection['free'])) {
            $description .= ' - incl. free WHOIS privacy';
        }

        $items = [[
            'type'        => 'DomainRegister',
            'relid'       => $domainId,
            'description' => $description,
            'amount'      => (float) ($item['recurring'] ?? 0),
            'taxed'       => $taxed,
        ]];

        foreach ((array) ($item['domain_addons'] ?? []) as $addon) {
            $amount = (float) ($addon['amount'] ?? 0);
            if ($amount <= 0.0) {
                continue; // free addons are covered by the description above
            }
            $items[] = [
                'type'        => $this->addonInvoiceType((string) ($addon['key'] ?? '')),
                'relid'       => $domainId,
                'description' => '   ' . $domain . ' - ' . ($addon['name'] ?? 'Domain Addon'),
                'amount'      => $amount,
                'taxed'       => $taxed,
            ];
        }

        return $items;
    }

    /**
     * Map an addon key to the WHMCS invoice item type.
     */
    private function addonInvoiceType(string $key): string
    {
        return match ($key) {
            'idprotect' => 'DomainAddonIDProtect',
            'dns'       => 'DomainAddonDNS',
            'email'     => 'DomainAddonEmail',
            default     => 'DomainRegister',
        };
    }

    /**
     * Create the registrant contact used when the customer chose an address
     * other than their billing address.
     *
     * @param array<string,mixed> $contact
     */
    private function createRegistrantContact(int $clientId, array $contact): int
    {
        $payload = [
            'userid'      => $clientId,
            'firstname'   => (string) ($contact['firstname'] ?? ''),
            'lastname'    => (string) ($contact['lastname'] ?? ''),
            'companyname' => (string) ($contact['companyname'] ?? ''),
            'email'       => (string) ($contact['email'] ?? ''),
            'address1'    => (string) ($contact['address1'] ?? ''),
            'address2'    => (string) ($contact['address2'] ?? ''),
            'city'        => (string) ($contact['city'] ?? ''),
            'state'       => (string) ($contact['state'] ?? ''),
            'postcode'    => (string) ($contact['postcode'] ?? ''),
            'country'     => strtoupper((string) ($contact['country'] ?? '')),
            'phonenumber' => (string) ($contact['phonenumber'] ?? ''),
            'domainemails' => 1,
        ];

        try {
            return (int) Capsule::table('tblcontacts')->insertGetId(
                $this->filterColumns('tblcontacts', $payload)
            );
        } catch (Throwable $e) {
            // A missing contact must not fail the order: WHMCS falls back to the
            // client profile when contactid is 0.
            logger('Registrant contact creation failed', ['error' => $e->getMessage()], 'error');
            return 0;
        }
    }

    /**
     * Nameservers keyed ns1..ns5 as WHMCS stores them on an order.
     *
     * @param array<int,string> $nameservers
     * @return array<string,string>
     */
    private function nameserverMap(array $nameservers): array
    {
        $map = [];
        foreach (array_slice(array_values($nameservers), 0, 5) as $index => $host) {
            $map['ns' . ($index + 1)] = (string) $host;
        }
        return $map;
    }

    /**
     * Drop any key the installed WHMCS schema does not have, so writes stay
     * compatible across WHMCS versions that add or remove columns.
     *
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    private function filterColumns(string $table, array $payload): array
    {
        if (!isset($this->columnCache[$table])) {
            try {
                $this->columnCache[$table] = Capsule::schema()->getColumnListing($table);
            } catch (Throwable $e) {
                $this->columnCache[$table] = [];
            }
        }

        $columns = $this->columnCache[$table];
        if ($columns === []) {
            return $payload; // schema introspection unavailable - write as-is
        }

        return array_intersect_key($payload, array_flip($columns));
    }

    /**
     * @param array<int,int> $serviceIds
     * @param array<int,int> $domainIds
     */
    private function fireHooks(int $orderId, int $invoiceId, array $serviceIds, int $clientId, array $domainIds = []): void
    {
        if (!function_exists('run_hook')) {
            return;
        }
        try {
            run_hook('InvoiceCreation', ['source' => 'dedicated-cart', 'invoiceid' => $invoiceId, 'status' => 'Unpaid']);
            run_hook('AfterShoppingCartCheckout', [
                'OrderID'    => $orderId,
                'ServiceIDs' => $serviceIds,
                'DomainIDs'  => $domainIds,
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
