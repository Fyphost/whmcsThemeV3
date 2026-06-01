<?php
/**
 * @var \DedicatedCart\Core\View $this
 * @var array<int,array<string,mixed>> $carts
 * @var array<string,int> $stats
 */
use function DedicatedCart\Support\url;
$this->layout('admin.layouts.admin', ['title' => 'Abandoned Carts', 'active' => 'abandoned']);
?>
<?php $this->section('content'); ?>
<div class="grid gap-4 sm:grid-cols-3">
    <div class="rounded-2xl border border-amber-200 bg-amber-50 p-5 dark:border-amber-800/40 dark:bg-amber-900/20">
        <div class="text-xs font-semibold uppercase tracking-wide text-amber-600">Abandoned</div>
        <div class="mt-1 text-2xl font-extrabold text-amber-700 dark:text-amber-300"><?= (int) $stats['abandoned'] ?></div>
    </div>
    <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-5 dark:border-emerald-800/40 dark:bg-emerald-900/20">
        <div class="text-xs font-semibold uppercase tracking-wide text-emerald-600">Recovered</div>
        <div class="mt-1 text-2xl font-extrabold text-emerald-700 dark:text-emerald-300"><?= (int) $stats['recovered'] ?></div>
    </div>
    <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        <div class="text-xs font-semibold uppercase tracking-wide text-slate-400">Reminders sent</div>
        <div class="mt-1 text-2xl font-extrabold"><?= (int) $stats['reminders'] ?></div>
    </div>
</div>

<div class="mt-6 rounded-2xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
    <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800"><h2 class="font-bold">Abandoned carts</h2></div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="text-left text-xs uppercase text-slate-400">
                <tr><th class="px-5 py-3">Customer</th><th class="px-5 py-3">Items</th><th class="px-5 py-3">Value</th><th class="px-5 py-3">Last activity</th><th class="px-5 py-3">Reminders</th><th class="px-5 py-3">Status</th><th class="px-5 py-3"></th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                <?php if (empty($carts)): ?>
                    <tr><td colspan="7" class="px-5 py-10 text-center text-slate-400">No abandoned carts. 🎉</td></tr>
                <?php else: foreach ($carts as $c): ?>
                    <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                        <td class="px-5 py-3">
                            <div><?= $this->e(trim(($c['firstname'] ?? '') . ' ' . ($c['lastname'] ?? ''))) ?: 'Guest' ?></div>
                            <div class="text-xs text-slate-400"><?= $this->e((string) ($c['email'] ?? '')) ?></div>
                        </td>
                        <td class="px-5 py-3"><?= (int) $c['item_count'] ?></td>
                        <td class="px-5 py-3 font-medium"><?= $this->e(number_format((float) $c['cart_total'], 2)) ?></td>
                        <td class="px-5 py-3 text-slate-400"><?= $this->e((string) $c['last_activity']) ?></td>
                        <td class="px-5 py-3"><?= (int) ($c['email_sent'] ?? 0) ?></td>
                        <td class="px-5 py-3">
                            <?php if (!empty($c['recovered_at'])): ?>
                                <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">Recovered</span>
                            <?php else: ?>
                                <span class="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-700 dark:bg-amber-900/40 dark:text-amber-300">Abandoned</span>
                            <?php endif; ?>
                        </td>
                        <td class="px-5 py-3 text-right">
                            <?php if (empty($c['recovered_at'])): ?>
                                <form method="post" action="<?= $this->e(url('admin/abandoned/' . $c['id'] . '/recover')) ?>">
                                    <input type="hidden" name="_token" value="<?= $this->e($csrf_token ?? '') ?>">
                                    <button class="rounded-lg bg-brand-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-brand-700">Send reminder</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php $this->endSection(); ?>
