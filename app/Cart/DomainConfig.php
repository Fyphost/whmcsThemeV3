<?php

declare(strict_types=1);

namespace DedicatedCart\Cart;

use function DedicatedCart\Support\countries;

/**
 * The customer's choices for a single domain-registration cart line.
 *
 * Like CartItem this stores ONLY choices - never prices. Prices are always
 * recomputed live from the WHMCS domain pricing tables so the cart can never
 * drift from configured TLD pricing.
 *
 * Nameservers:
 *   'default' -> the registrar/host default nameservers are used (WHMCS fills
 *                these in at registration time).
 *   'custom'  -> the customer's own nameservers, validated as hostnames.
 *
 * Registrant address:
 *   useBillingContact = true  -> the WHMCS client profile (the same billing
 *                               address collected at checkout) is used as the
 *                               registrant contact. This is the default.
 *   useBillingContact = false -> the separate `contact` details are used, and
 *                               a WHMCS contact record is created at order time.
 */
final class DomainConfig
{
    public const NS_DEFAULT = 'default';
    public const NS_CUSTOM = 'custom';

    /** Maximum nameservers WHMCS supports per domain (ns1..ns5). */
    public const MAX_NAMESERVERS = 5;

    /** Contact fields mirrored from the WHMCS tblcontacts schema. */
    public const CONTACT_FIELDS = [
        'firstname', 'lastname', 'companyname', 'email', 'address1', 'address2',
        'city', 'state', 'postcode', 'country', 'phonenumber',
    ];

    /**
     * @param array<int,string> $nameservers
     * @param array<string,string> $contact
     */
    public function __construct(
        public int $registrationPeriod = 1,
        public bool $idProtection = false,
        public bool $dnsManagement = false,
        public bool $emailForwarding = false,
        public string $nameserverMode = self::NS_DEFAULT,
        public array $nameservers = [],
        public bool $useBillingContact = true,
        public array $contact = []
    ) {
        $this->registrationPeriod = self::clampPeriod($registrationPeriod);
        $this->nameserverMode = $nameserverMode === self::NS_CUSTOM ? self::NS_CUSTOM : self::NS_DEFAULT;
        $this->nameservers = self::sanitiseNameservers($nameservers);
        $this->contact = self::sanitiseContact($contact);

        // Custom nameservers need at least two entries to be usable; fall back
        // to the defaults rather than sending a registrar an unusable set.
        if ($this->nameserverMode === self::NS_CUSTOM && count($this->nameservers) < 2) {
            $this->nameserverMode = self::NS_DEFAULT;
            $this->nameservers = [];
        }
        if ($this->nameserverMode === self::NS_DEFAULT) {
            $this->nameservers = [];
        }

        // A custom registrant contact is only meaningful when it is complete.
        if (!$this->useBillingContact && !self::contactIsComplete($this->contact)) {
            $this->useBillingContact = true;
        }
        if ($this->useBillingContact) {
            $this->contact = [];
        }
    }

    /**
     * Nameservers keyed ns1..ns5, as WHMCS stores them on an order.
     *
     * @return array<string,string>
     */
    public function nameserverMap(): array
    {
        $map = [];
        foreach (array_values($this->nameservers) as $index => $host) {
            $map['ns' . ($index + 1)] = $host;
        }
        return $map;
    }

    public static function clampPeriod(int $years): int
    {
        return max(1, min(10, $years));
    }

    /**
     * @param array<int,string> $hosts
     * @return array<int,string>
     */
    public static function sanitiseNameservers(array $hosts): array
    {
        $clean = [];
        foreach ($hosts as $host) {
            if (!is_scalar($host)) {
                continue;
            }
            $host = strtolower(trim((string) $host));
            $host = rtrim($host, '.');
            if ($host === '' || !self::isValidHostname($host) || in_array($host, $clean, true)) {
                continue;
            }
            $clean[] = $host;
            if (count($clean) >= self::MAX_NAMESERVERS) {
                break;
            }
        }
        return $clean;
    }

    /**
     * Hostname validation that also accepts punycode/IDN labels ("xn--...").
     */
    public static function isValidHostname(string $host): bool
    {
        return (bool) preg_match(
            '/^(?=.{4,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:[a-z]{2,63}|xn--[a-z0-9-]{2,59})$/',
            $host
        );
    }

    /**
     * @param array<string,mixed> $contact
     * @return array<string,string>
     */
    public static function sanitiseContact(array $contact): array
    {
        $clean = [];
        foreach (self::CONTACT_FIELDS as $field) {
            $value = $contact[$field] ?? '';
            if (!is_scalar($value)) {
                continue;
            }
            $value = trim((string) $value);
            if ($value === '') {
                continue;
            }
            if ($field === 'country') {
                // Must be a real ISO 3166-1 alpha-2 code; anything else is
                // dropped so an incomplete contact falls back to billing.
                $value = strtoupper($value);
                if (!array_key_exists($value, countries())) {
                    continue;
                }
            }
            $clean[$field] = $value;
        }
        return $clean;
    }

    /**
     * A registrant contact is only usable when the registry-required fields are
     * present. Anything less and we fall back to the billing profile.
     *
     * @param array<string,string> $contact
     */
    public static function contactIsComplete(array $contact): bool
    {
        foreach (['firstname', 'lastname', 'email', 'address1', 'city', 'state', 'postcode', 'country', 'phonenumber'] as $required) {
            if (trim((string) ($contact[$required] ?? '')) === '') {
                return false;
            }
        }
        return filter_var($contact['email'], FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $nameservers = $data['nameservers'] ?? [];
        if (is_string($nameservers)) {
            $nameservers = preg_split('/[\s,]+/', $nameservers) ?: [];
        }

        return new self(
            (int) ($data['registration_period'] ?? 1),
            (bool) ($data['id_protection'] ?? false),
            (bool) ($data['dns_management'] ?? false),
            (bool) ($data['email_forwarding'] ?? false),
            (string) ($data['nameserver_mode'] ?? self::NS_DEFAULT),
            is_array($nameservers) ? $nameservers : [],
            (bool) ($data['use_billing_contact'] ?? true),
            is_array($data['contact'] ?? null) ? $data['contact'] : []
        );
    }

    /**
     * @return array<string,mixed>
     */
    public function toArray(): array
    {
        return [
            'registration_period' => $this->registrationPeriod,
            'id_protection'       => $this->idProtection,
            'dns_management'      => $this->dnsManagement,
            'email_forwarding'    => $this->emailForwarding,
            'nameserver_mode'     => $this->nameserverMode,
            'nameservers'         => $this->nameservers,
            'use_billing_contact' => $this->useBillingContact,
            'contact'             => $this->contact,
        ];
    }
}
