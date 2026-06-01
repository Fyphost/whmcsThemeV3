<?php
/**
 * @var \DedicatedCart\Core\View $this
 * @var array<int,array<string,mixed>> $products
 */
use function DedicatedCart\Support\url;
$this->layout('layouts.app', ['title' => 'Compare Plans']);
$rows = ['cpu' => 'CPU', 'ram' => 'RAM', 'storage' => 'Storage', 'bandwidth' => 'Bandwidth', 'location' => 'Location'];
?>
<?php $this->section('content'); ?>
<div class="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
    <h1 class="text-3xl font-extrabold tracking-tight">Compare Dedicated Servers</h1>
    <p class="mt-2 text-slate-500 dark:text-slate-400">Side-by-side specs to help you choose the right machine.</p>

    <?php if (empty($products)): ?>
        <div class="mt-8 rounded-2xl border border-dashed border-slate-300 p-12 text-center text-slate-500 dark:border-slate-700">No products to compare.</div>
    <?php else: ?>
    <div class="mt-8 overflow-x-auto thin-scroll">
        <table class="w-full min-w-[640px] border-separate border-spacing-0 text-sm">
            <thead>
                <tr>
                    <th class="sticky left-0 bg-slate-50 p-4 text-left dark:bg-slate-900"></th>
                    <?php foreach ($products as $p): ?>
                        <th class="border-b border-slate-200 p-4 text-left dark:border-slate-800">
                            <div class="text-base font-bold"><?= $this->e($p['name']) ?></div>
                            <?php $from = $p['from_price'] ?? null; $cur = $p['pricing']['currency']; ?>
                            <?php if ($from): ?>
                                <div class="mt-1 text-brand-600"><?= $this->e($cur['prefix'] . number_format((float) $from['amount'], 2) . $cur['suffix']) ?>/<?= $this->e(strtolower($from['label'])) ?></div>
                            <?php endif; ?>
                        </th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $key => $label): ?>
                    <tr>
                        <td class="sticky left-0 bg-white p-4 font-semibold text-slate-500 dark:bg-slate-950"><?= $this->e($label) ?></td>
                        <?php foreach ($products as $p): ?>
                            <td class="border-b border-slate-100 p-4 dark:border-slate-800"><?= $this->e($p['specs'][$key] ?? '—') ?: '—' ?></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                <tr>
                    <td class="sticky left-0 bg-white p-4 dark:bg-slate-950"></td>
                    <?php foreach ($products as $p): ?>
                        <td class="p-4">
                            <a href="<?= $this->e(url('servers/' . $p['id'])) ?>" class="inline-block rounded-lg bg-brand-600 px-4 py-2 text-xs font-semibold text-white hover:bg-brand-700">Configure</a>
                        </td>
                    <?php endforeach; ?>
                </tr>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>
<?php $this->endSection(); ?>
