<?php
/**
 * @var \DedicatedCart\Core\View $this
 * @var array<string,mixed> $stats
 * @var array<int,array<string,mixed>> $recentOrders
 */
use function DedicatedCart\Support\url;
$this->layout('admin.layouts.admin', ['title' => 'Dashboard', 'active' => 'dashboard']);
$p = $stats['revenue_prefix'] ?? '';
$cards = [
    ['Revenue (30d)', $p . number_format((float) $stats['revenue'], 2), 'emerald'],
    ['Orders (30d)', (string) $stats['orders_total'], 'brand'],
    ['Avg order value', $p . number_format((float) $stats['aov'], 2), 'indigo'],
    ['Conversion rate', $stats['conversion_rate'] . '%', 'violet'],
];
?>
<?php $this->section('content'); ?>
<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <?php foreach ($cards as $c): ?>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
            <div class="text-xs font-semibold uppercase tracking-wide text-slate-400"><?= $this->e($c[0]) ?></div>
            <div class="mt-2 text-2xl font-extrabold"><?= $this->e($c[1]) ?></div>
        </div>
    <?php endforeach; ?>
</div>

<div class="mt-4 grid gap-4 sm:grid-cols-3">
    <div class="rounded-2xl border border-amber-200 bg-amber-50 p-5 dark:border-amber-800/40 dark:bg-amber-900/20">
        <div class="text-xs font-semibold uppercase tracking-wide text-amber-600">Pending orders</div>
        <div class="mt-1 text-xl font-bold text-amber-700 dark:text-amber-300"><?= (int) $stats['orders_pending'] ?></div>
    </div>
    <div class="rounded-2xl border border-rose-200 bg-rose-50 p-5 dark:border-rose-800/40 dark:bg-rose-900/20">
        <div class="text-xs font-semibold uppercase tracking-wide text-rose-600">Failed / cancelled</div>
        <div class="mt-1 text-xl font-bold text-rose-700 dark:text-rose-300"><?= (int) $stats['orders_failed'] ?></div>
    </div>
    <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        <div class="text-xs font-semibold uppercase tracking-wide text-slate-400">Abandoned carts</div>
        <div class="mt-1 text-xl font-bold"><?= (int) $stats['carts_abandoned'] ?></div>
    </div>
</div>

<div class="mt-6 rounded-2xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
    <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4 dark:border-slate-800">
        <h2 class="font-bold">Recent orders</h2>
        <a href="<?= $this->e(url('admin/orders')) ?>" class="text-sm text-brand-600 hover:underline">View all</a>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="text-left text-xs uppercase text-slate-400">
                <tr><th class="px-5 py-3">Order</th><th class="px-5 py-3">Customer</th><th class="px-5 py-3">Amount</th><th class="px-5 py-3">Status</th><th class="px-5 py-3">Date</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                <?php if (empty($recentOrders)): ?>
                    <tr><td colspan="5" class="px-5 py-8 text-center text-slate-400">No orders yet.</td></tr>
                <?php else: foreach ($recentOrders as $o): ?>
                    <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                        <td class="px-5 py-3"><a href="<?= $this->e(url('admin/orders/' . $o['id'])) ?>" class="font-semibold text-brand-600">#<?= $this->e((string) $o['ordernum']) ?></a></td>
                        <td class="px-5 py-3"><?= $this->e(trim(($o['firstname'] ?? '') . ' ' . ($o['lastname'] ?? ''))) ?: '—' ?></td>
                        <td class="px-5 py-3"><?= $this->e($p . number_format((float) $o['amount'], 2)) ?></td>
                        <td class="px-5 py-3"><?= $this->partial('admin.partials.status', ['status' => $o['status']]) ?></td>
                        <td class="px-5 py-3 text-slate-400"><?= $this->e((string) $o['date']) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php $this->endSection(); ?>
