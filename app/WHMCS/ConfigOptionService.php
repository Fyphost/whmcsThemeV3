<?php

declare(strict_types=1);

namespace DedicatedCart\WHMCS;

use Throwable;
use WHMCS\Database\Capsule;

/**
 * Loads WHMCS configurable options for a product so the cart can offer RAM /
 * storage upgrades, additional IPs, control panels, operating systems, backup,
 * DDoS protection and managed services - whatever the admin has configured.
 *
 * Schema:
 *   tblproductconfiglinks   pid  <-> gid (config option group)
 *   tblproductconfiggroups  id, name, description
 *   tblproductconfigoptions id, gid, optionname, optiontype, qtyminimum, qtymaximum
 *   tblproductconfigoptionssub id, configid, optionname  (the choices)
 *   tblpricing              type='configoptions', relid = sub option id
 *
 * optiontype: 1 dropdown, 2 radio, 3 yes/no, 4 quantity.
 */
final class ConfigOptionService
{
    public function __construct(private PricingService $pricing)
    {
    }

    /**
     * @return array<int,array<string,mixed>> Config option groups for a product.
     */
    public function forProduct(int $productId, int $currencyId = 0): array
    {
        try {
            $groupIds = Capsule::table('tblproductconfiglinks')
                ->where('pid', $productId)
                ->pluck('gid')
                ->map(fn ($g) => (int) $g)
                ->all();
        } catch (Throwable $e) {
            return [];
        }

        if ($groupIds === []) {
            return [];
        }

        $groups = [];
        foreach ($groupIds as $gid) {
            $group = $this->loadGroup($gid, $currencyId);
            if ($group !== null && $group['options'] !== []) {
                $groups[] = $group;
            }
        }

        return $groups;
    }

    /**
     * @return array<string,mixed>|null
     */
    private function loadGroup(int $gid, int $currencyId): ?array
    {
        $groupRow = Capsule::table('tblproductconfiggroups')->where('id', $gid)->first();
        if (!$groupRow) {
            return null;
        }

        $optionRows = Capsule::table('tblproductconfigoptions')
            ->where('gid', $gid)
            ->where('hidden', 0)
            ->orderBy('order')
            ->get();

        $options = [];
        foreach ($optionRows as $optionRow) {
            $options[] = $this->loadOption((array) $optionRow, $currencyId);
        }

        return [
            'id'          => $gid,
            'name'        => (string) $groupRow->name,
            'description' => (string) $groupRow->description,
            'options'     => array_values(array_filter($options)),
        ];
    }

    /**
     * @param array<string,mixed> $optionRow
     * @return array<string,mixed>|null
     */
    private function loadOption(array $optionRow, int $currencyId): ?array
    {
        $optionId = (int) $optionRow['id'];
        $type = (int) $optionRow['optiontype'];

        $subRows = Capsule::table('tblproductconfigoptionssub')
            ->where('configid', $optionId)
            ->where('hidden', 0)
            ->orderBy('sortorder')
            ->get();

        $choices = [];
        foreach ($subRows as $subRow) {
            $pricing = $this->pricing->forConfigOption((int) $subRow->id, $currencyId);
            $choices[] = [
                'id'      => (int) $subRow->id,
                'name'    => (string) $subRow->optionname,
                'pricing' => $pricing,
            ];
        }

        if ($choices === []) {
            return null;
        }

        return [
            'id'          => $optionId,
            'name'        => (string) $optionRow['optionname'],
            'type'        => $type,
            'type_label'  => $this->typeLabel($type),
            'qtyminimum'  => (int) ($optionRow['qtyminimum'] ?? 0),
            'qtymaximum'  => (int) ($optionRow['qtymaximum'] ?? 0),
            'required'    => $type === 1 || $type === 2, // dropdowns/radios need a selection
            'choices'     => $choices,
        ];
    }

    private function typeLabel(int $type): string
    {
        return match ($type) {
            1 => 'dropdown',
            2 => 'radio',
            3 => 'yesno',
            4 => 'quantity',
            default => 'dropdown',
        };
    }

    /**
     * Resolve the recurring + setup price for a chosen sub-option on a cycle.
     *
     * @return array{recurring:float,setup:float}
     */
    public function priceFor(int $subOptionId, string $cycleKey, int $qty = 1, int $currencyId = 0): array
    {
        $pricing = $this->pricing->forConfigOption($subOptionId, $currencyId);
        $cycle = $pricing['cycles'][$cycleKey] ?? null;
        if ($cycle === null) {
            return ['recurring' => 0.0, 'setup' => 0.0];
        }
        $qty = max(1, $qty);
        return [
            'recurring' => (float) $cycle['amount'] * $qty,
            'setup'     => (float) $cycle['setup'] * $qty,
        ];
    }
}
