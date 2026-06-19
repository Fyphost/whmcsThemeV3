<?php

declare(strict_types=1);

namespace DedicatedCart\Catalog;

use function DedicatedCart\Support\config;

/**
 * Classifies a WHMCS product into a cart "product type" so the configurator
 * can render the right experience:
 *
 *   hosting   -> shared/reseller hosting (domain step, free-domain offer)
 *   vps       -> VPS/cloud (OS, location and other configurable options)
 *   dedicated -> dedicated/bare-metal servers
 *   other     -> anything else (generic configurable options)
 *
 * Resolution order:
 *   1. Explicit map in config (catalog.type_map: gid => type)
 *   2. The WHMCS server module (tblproducts.servertype)
 *   3. Heuristics on the product + group name
 */
final class ProductType
{
    public const HOSTING = 'hosting';
    public const VPS = 'vps';
    public const DEDICATED = 'dedicated';
    public const OTHER = 'other';

    /** Server modules that indicate shared/reseller hosting control panels. */
    private const HOSTING_MODULES = [
        'cpanel', 'directadmin', 'plesk', 'ols', 'olspanel', 'cyberpanel',
        'interworx', 'webcp', 'centos', 'hostingaccount', 'enhance',
    ];

    /** Server modules that indicate VPS / cloud virtualisation. */
    private const VPS_MODULES = [
        'proxmoxvps', 'proxmoxkvm', 'proxmox', 'virtualizor', 'solusvmpro',
        'solusvm', 'cloud', 'vps', 'kvm', 'openvz', 'virtfusion', 'vultr', 'lxc',
    ];

    /**
     * @param array<string,mixed> $row Raw tblproducts row (or hydrated product with gid/name/servertype).
     */
    public static function resolve(array $row): string
    {
        $gid = (int) ($row['gid'] ?? 0);
        $map = (array) config('catalog.type_map', []);
        if ($gid > 0 && isset($map[$gid])) {
            $mapped = strtolower((string) $map[$gid]);
            if (in_array($mapped, [self::HOSTING, self::VPS, self::DEDICATED, self::OTHER], true)) {
                return $mapped;
            }
        }

        $module = strtolower((string) ($row['servertype'] ?? ''));
        if ($module !== '') {
            if (self::matches($module, self::VPS_MODULES)) {
                return self::VPS;
            }
            if (self::matches($module, self::HOSTING_MODULES)) {
                return self::HOSTING;
            }
        }

        $haystack = strtolower(trim(((string) ($row['name'] ?? '')) . ' ' . ((string) ($row['group_name'] ?? ''))));
        return match (true) {
            str_contains($haystack, 'dedicated'), str_contains($haystack, 'bare metal'), str_contains($haystack, 'bare-metal') => self::DEDICATED,
            str_contains($haystack, 'vps'), str_contains($haystack, 'cloud'), str_contains($haystack, 'kvm'), str_contains($haystack, 'virtual') => self::VPS,
            str_contains($haystack, 'hosting'), str_contains($haystack, 'shared'), str_contains($haystack, 'reseller'), str_contains($haystack, 'wordpress'), str_contains($haystack, 'cpanel') => self::HOSTING,
            default => self::OTHER,
        };
    }

    /**
     * Free-domain offer derived from WHMCS product columns.
     *
     * @param array<string,mixed> $row Raw tblproducts row.
     * @return array{enabled:bool,terms:array<int,string>,tlds:array<int,string>}
     */
    public static function freeDomain(array $row): array
    {
        $mode = strtolower(trim((string) ($row['freedomain'] ?? '')));
        $enabled = $mode !== '' && $mode !== '0' && $mode !== 'none';

        $terms = array_values(array_filter(array_map(
            'trim',
            explode(',', strtolower((string) ($row['freedomainpaymentterms'] ?? '')))
        )));
        $tlds = array_values(array_filter(array_map(
            static fn ($t) => ltrim(strtolower(trim((string) $t)), '.'),
            explode(',', (string) ($row['freedomaintlds'] ?? ''))
        )));

        return [
            'enabled' => $enabled,
            'terms'   => $terms,
            'tlds'    => $tlds,
        ];
    }

    /**
     * @param array<int,string> $needles
     */
    private static function matches(string $module, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (str_contains($module, $needle)) {
                return true;
            }
        }
        return false;
    }
}
