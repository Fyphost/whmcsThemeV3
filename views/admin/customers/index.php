<?php
/**
 * @var \DedicatedCart\Core\View $this
 * @var array<int,array<string,mixed>> $customers
 */
use function DedicatedCart\Support\url;
$this->layout('admin.layouts.admin', ['title' => 'Customers', 'active' => 'customers']);
$pages = (int) ceil(($total ?? 0) / max(1, $perPage ?? 25));
?>
<?php $this->section('content'); ?>
<div class="rounded-2xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
    <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4 dark:border-slate-800">
        <h2 class="font-bold"><?= (int) $total ?> customers</h2>
        <form method="get" action="<?= $this->e(url('admin/customers')) ?>" class="flex gap-2">
            <input type="search" name="q" value="<?= $this->e((string) $search) ?>" placeholder="Search name, email, company…" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-800">
            <button class="rounded-lg bg-slate-800 px-3 py-1.5 text-sm font-semibold text-white dark:bg-slate-700">Search</button>
        </form>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="text-left text-xs uppercase text-slate-400"><tr><th class="px-5 py-3">Name</th><th class="px-5 py-3">Email</th><th class="px-5 py-3">Company</th><th class="px-5 py-3">Country</th><th class="px-5 py-3">Status</th></tr></thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                <?php if (empty($customers)): ?>
                    <tr><td colspan="5" class="px-5 py-10 text-center text-slate-400">No customers found.</td></tr>
                <?php else: foreach ($customers as $c): ?>
                    <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                        <td class="px-5 py-3"><a href="<?= $this->e(url('admin/customers/' . $c['id'])) ?>" class="font-semibold text-brand-600"><?= $this->e(trim(($c['firstname'] ?? '') . ' ' . ($c['lastname'] ?? ''))) ?: '—' ?></a></td>
                        <td class="px-5 py-3 text-slate-500"><?= $this->e((string) $c['email']) ?></td>
                        <td class="px-5 py-3 text-slate-500"><?= $this->e((string) ($c['companyname'] ?? '')) ?: '—' ?></td>
                        <td class="px-5 py-3 text-slate-500"><?= $this->e((string) ($c['country'] ?? '')) ?></td>
                        <td class="px-5 py-3"><?= $this->partial('admin.partials.status', ['status' => $c['status']]) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($pages > 1): ?>
        <div class="flex items-center justify-end gap-1 border-t border-slate-200 px-5 py-3 text-sm dark:border-slate-800">
            <?php for ($i = max(1, $page - 2); $i <= min($pages, $page + 2); $i++): ?>
                <a href="<?= $this->e(url('admin/customers?q=' . urlencode((string) $search) . '&page=' . $i)) ?>" class="rounded-md px-3 py-1 <?= $i === $page ? 'bg-brand-600 text-white' : 'hover:bg-slate-100 dark:hover:bg-slate-800' ?>"><?= $i ?></a>
            <?php endfor; ?>
        </div>
    <?php endif; ?>
</div>
<?php $this->endSection(); ?>
