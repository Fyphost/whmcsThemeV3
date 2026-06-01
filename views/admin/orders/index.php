<?php
/**
 * @var \DedicatedCart\Core\View $this
 * @var array<int,array<string,mixed>> $orders
 */
use function DedicatedCart\Support\url;
$this->layout('admin.layouts.admin', ['title' => 'Orders', 'active' => 'orders']);
$tabs = ['all' => 'All', 'pending' => 'Pending', 'active' => 'Active', 'failed' => 'Failed'];
$pages = (int) ceil(($total ?? 0) / max(1, $perPage ?? 25));
?>
<?php $this->section('content'); ?>
<div class="rounded-2xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
        <div class="flex gap-1">
            <?php foreach ($tabs as $key => $label): ?>
                <a href="<?= $this->e(url('admin/orders?status=' . $key)) ?>" class="rounded-lg px-3 py-1.5 text-sm font-medium <?= ($filter === $key) ? 'bg-brand-600 text-white' : 'text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800' ?>"><?= $this->e($label) ?></a>
            <?php endforeach; ?>
        </div>
        <form method="get" action="<?= $this->e(url('admin/orders')) ?>" class="flex gap-2">
            <input type="hidden" name="status" value="<?= $this->e((string) $filter) ?>">
            <input type="search" name="q" value="<?= $this->e((string) $search) ?>" placeholder="Search order #, email…" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-800">
            <button class="rounded-lg bg-slate-800 px-3 py-1.5 text-sm font-semibold text-white dark:bg-slate-700">Search</button>
        </form>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="text-left text-xs uppercase text-slate-400">
                <tr><th class="px-5 py-3">Order</th><th class="px-5 py-3">Customer</th><th class="px-5 py-3">Payment</th><th class="px-5 py-3">Amount</th><th class="px-5 py-3">Status</th><th class="px-5 py-3">Date</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                <?php if (empty($orders)): ?>
                    <tr><td colspan="6" class="px-5 py-10 text-center text-slate-400">No orders found.</td></tr>
                <?php else: foreach ($orders as $o): ?>
                    <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                        <td class="px-5 py-3"><a href="<?= $this->e(url('admin/orders/' . $o['id'])) ?>" class="font-semibold text-brand-600">#<?= $this->e((string) $o['ordernum']) ?></a></td>
                        <td class="px-5 py-3">
                            <div><?= $this->e(trim(($o['firstname'] ?? '') . ' ' . ($o['lastname'] ?? ''))) ?: '—' ?></div>
                            <div class="text-xs text-slate-400"><?= $this->e((string) ($o['email'] ?? '')) ?></div>
                        </td>
                        <td class="px-5 py-3 text-slate-500"><?= $this->e((string) $o['paymentmethod']) ?></td>
                        <td class="px-5 py-3 font-medium"><?= $this->e(number_format((float) $o['amount'], 2)) ?></td>
                        <td class="px-5 py-3"><?= $this->partial('admin.partials.status', ['status' => $o['status']]) ?></td>
                        <td class="px-5 py-3 text-slate-400"><?= $this->e((string) $o['date']) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($pages > 1): ?>
        <div class="flex items-center justify-between border-t border-slate-200 px-5 py-3 text-sm dark:border-slate-800">
            <span class="text-slate-400"><?= (int) $total ?> orders</span>
            <div class="flex gap-1">
                <?php for ($i = max(1, $page - 2); $i <= min($pages, $page + 2); $i++): ?>
                    <a href="<?= $this->e(url('admin/orders?status=' . $filter . '&q=' . urlencode((string) $search) . '&page=' . $i)) ?>" class="rounded-md px-3 py-1 <?= $i === $page ? 'bg-brand-600 text-white' : 'hover:bg-slate-100 dark:hover:bg-slate-800' ?>"><?= $i ?></a>
                <?php endfor; ?>
            </div>
        </div>
    <?php endif; ?>
</div>
<?php $this->endSection(); ?>
