<?php
/**
 * @var \DedicatedCart\Core\View $this
 * @var array<string,mixed> $product
 */
use function DedicatedCart\Support\url;

$specs = $product['specs'] ?? [];
$from = $product['from_price'] ?? null;
$currency = $product['pricing']['currency'] ?? ['prefix' => '', 'suffix' => ''];
?>
<div class="group flex flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm transition hover:-translate-y-1 hover:shadow-xl dark:border-slate-800 dark:bg-slate-900">
    <div class="border-b border-slate-100 p-6 dark:border-slate-800">
        <div class="flex items-center justify-between">
            <h3 class="text-lg font-bold"><?= $this->e($product['name']) ?></h3>
            <?php if (!empty($specs['location'])): ?>
                <span class="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>
                    <?= $this->e($specs['location']) ?>
                </span>
            <?php endif; ?>
        </div>
        <?php if ($from): ?>
            <div class="mt-4 flex items-baseline gap-1">
                <span class="text-3xl font-extrabold"><?= $this->e($currency['prefix'] . number_format((float) $from['amount'], 2) . $currency['suffix']) ?></span>
                <span class="text-sm text-slate-500">/ <?= $this->e(strtolower($from['label'])) ?></span>
            </div>
        <?php else: ?>
            <div class="mt-4 text-sm text-slate-500">Contact us for pricing</div>
        <?php endif; ?>
    </div>
    <div class="flex-1 space-y-3 p-6 text-sm">
        <?php foreach ([
            'cpu' => ['CPU', 'M9 17V7m0 10a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2h2a2 2 0 012 2m0 10h6'],
            'ram' => ['RAM', 'M4 6h16M4 12h16M4 18h16'],
            'storage' => ['Storage', 'M3 7h18M3 12h18M3 17h18'],
            'bandwidth' => ['Bandwidth', 'M13 10V3L4 14h7v7l9-11h-7z'],
        ] as $key => $meta): ?>
            <?php if (!empty($specs[$key])): ?>
                <div class="flex items-center gap-3">
                    <svg class="h-4 w-4 flex-none text-brand-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path d="<?= $meta[1] ?>"/></svg>
                    <span class="text-slate-400"><?= $this->e($meta[0]) ?>:</span>
                    <span class="font-medium"><?= $this->e($specs[$key]) ?></span>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
    <div class="p-6 pt-0">
        <a href="<?= $this->e(url('servers/' . $product['id'])) ?>" class="block w-full rounded-xl bg-brand-600 px-4 py-2.5 text-center text-sm font-semibold text-white transition hover:bg-brand-700 group-hover:bg-brand-700">
            Configure &amp; Order
        </a>
    </div>
</div>
