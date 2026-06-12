<?php

declare(strict_types=1);

namespace DedicatedCart\WHMCS;

use Throwable;
use WHMCS\Database\Capsule;

/**
 * Reads dedicated server products straight from tblproducts / tblpricing /
 * tblproductgroups.
 *
 * Hardware specs (CPU, RAM, Storage, Bandwidth, Location) are not first-class
 * WHMCS columns, so we resolve them from a small, documented convention inside
 * the product description:
 *
 *   [specs]{"cpu":"...","ram":"...","storage":"...","bandwidth":"...","location":"..."}[/specs]
 *
 * If that block is absent we fall back to parsing "Label: value" lines and to
 * the product group name for location.
 */
final class ProductService
{
    public function __construct(private PricingService $pricing)
    {
    }

    /**
     * List products with pricing + specs, optionally filtered by group.
     *
     * @param array{group?:int,search?:string,location?:string,sort?:string} $filters
     * @return array<int,array<string,mixed>>
     */
    public function list(array $filters = [], int $currencyId = 0): array
    {
        $query = Capsule::table('tblproducts')
            ->where('hidden', '=', 0)
            ->where('retired', '=', 0);

        if (!empty($filters['group'])) {
            $query->where('gid', (int) $filters['group']);
        }

        if (!empty($filters['search'])) {
            $term = '%' . str_replace('%', '\\%', (string) $filters['search']) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', $term)->orWhere('description', 'like', $term);
            });
        }

        $rows = $query->orderBy('order', 'asc')->orderBy('id', 'asc')->get();

        $products = [];
        foreach ($rows as $row) {
            $product = $this->hydrate((array) $row, $currencyId);

            if (!empty($filters['location'])) {
                $loc = strtolower((string) $product['specs']['location']);
                if (!str_contains($loc, strtolower((string) $filters['location']))) {
                    continue;
                }
            }
            $products[] = $product;
        }

        return $this->sort($products, (string) ($filters['sort'] ?? 'recommended'));
    }

    /**
     * @return array<string,mixed>|null
     */
    public function find(int $productId, int $currencyId = 0): ?array
    {
        try {
            $row = Capsule::table('tblproducts')->where('id', $productId)->first();
            if (!$row) {
                return null;
            }
            return $this->hydrate((array) $row, $currencyId);
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * @return array<int,array{id:int,name:string}>
     */
    public function groups(): array
    {
        try {
            return Capsule::table('tblproductgroups')
                ->where('hidden', 0)
                ->orderBy('order')
                ->get(['id', 'name'])
                ->map(fn ($g) => ['id' => (int) $g->id, 'name' => (string) $g->name])
                ->all();
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * Distinct locations across all visible products (for the filter sidebar).
     *
     * @return array<int,string>
     */
    public function locations(): array
    {
        $locations = [];
        foreach ($this->list() as $product) {
            $loc = trim((string) $product['specs']['location']);
            if ($loc !== '') {
                $locations[$loc] = true;
            }
        }
        return array_keys($locations);
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function hydrate(array $row, int $currencyId): array
    {
        $productId = (int) $row['id'];
        $pricing = $this->pricing->forProduct($productId, $currencyId);
        $specs = $this->extractSpecs((string) ($row['description'] ?? ''), (int) ($row['gid'] ?? 0));

        return [
            'id'           => $productId,
            'gid'          => (int) ($row['gid'] ?? 0),
            'type'         => (string) ($row['type'] ?? 'server'),
            'product_type' => \DedicatedCart\Catalog\ProductType::resolve($row),
            'free_domain'  => \DedicatedCart\Catalog\ProductType::freeDomain($row),
            'name'         => (string) $row['name'],
            'description'  => $this->cleanDescription((string) ($row['description'] ?? '')),
            'specs'        => $specs,
            'pricing'      => $pricing,
            'from_price'   => $pricing['from'] ?? null,
            'cycles'       => $pricing['cycles'] ?? [],
            'paytype'      => (string) ($row['paytype'] ?? 'recurring'),
            'stock_control' => (int) ($row['stockcontrol'] ?? 0) === 1,
            'qty'          => (int) ($row['qty'] ?? 0),
        ];
    }

    /**
     * @return array<string,string>
     */
    private function extractSpecs(string $description, int $groupId): array
    {
        $specs = ['cpu' => '', 'ram' => '', 'storage' => '', 'bandwidth' => '', 'location' => ''];

        // Preferred: explicit [specs]{json}[/specs] block.
        if (preg_match('/\[specs\](.*?)\[\/specs\]/is', $description, $m)) {
            $json = json_decode(trim($m[1]), true);
            if (is_array($json)) {
                foreach ($specs as $key => $_) {
                    if (isset($json[$key])) {
                        $specs[$key] = (string) $json[$key];
                    }
                }
                return $this->fillLocation($specs, $groupId);
            }
        }

        // Fallback: "Label: value" lines anywhere in the description.
        $plain = strip_tags(str_replace(['<br>', '<br/>', '<br />', '</li>', '</p>'], "\n", $description));
        foreach (explode("\n", $plain) as $line) {
            if (!str_contains($line, ':')) {
                continue;
            }
            [$label, $value] = array_map('trim', explode(':', $line, 2));
            $key = strtolower($label);
            $key = match (true) {
                str_contains($key, 'cpu'), str_contains($key, 'processor') => 'cpu',
                str_contains($key, 'ram'), str_contains($key, 'memory')     => 'ram',
                str_contains($key, 'storage'), str_contains($key, 'disk'), str_contains($key, 'ssd'), str_contains($key, 'nvme') => 'storage',
                str_contains($key, 'bandwidth'), str_contains($key, 'transfer') => 'bandwidth',
                str_contains($key, 'location'), str_contains($key, 'datacenter') => 'location',
                default => null,
            };
            if ($key !== null && $specs[$key] === '' && $value !== '') {
                $specs[$key] = $value;
            }
        }

        return $this->fillLocation($specs, $groupId);
    }

    /**
     * @param array<string,string> $specs
     * @return array<string,string>
     */
    private function fillLocation(array $specs, int $groupId): array
    {
        if ($specs['location'] === '' && $groupId > 0) {
            try {
                $group = Capsule::table('tblproductgroups')->where('id', $groupId)->first();
                if ($group) {
                    $specs['location'] = (string) $group->name;
                }
            } catch (Throwable $e) {
                // ignore
            }
        }
        return $specs;
    }

    private function cleanDescription(string $description): string
    {
        return trim((string) preg_replace('/\[specs\].*?\[\/specs\]/is', '', $description));
    }

    /**
     * @param array<int,array<string,mixed>> $products
     * @return array<int,array<string,mixed>>
     */
    private function sort(array $products, string $sort): array
    {
        $priceOf = static fn (array $p): float => (float) ($p['from_price']['amount'] ?? PHP_FLOAT_MAX);

        usort($products, function (array $a, array $b) use ($sort, $priceOf) {
            return match ($sort) {
                'price_asc'  => $priceOf($a) <=> $priceOf($b),
                'price_desc' => $priceOf($b) <=> $priceOf($a),
                'name'       => strcasecmp((string) $a['name'], (string) $b['name']),
                default      => 0,
            };
        });

        return $products;
    }
}
