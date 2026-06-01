<?php
/**
 * @var \DedicatedCart\Core\View $this
 * @var array<string,mixed> $stats
 * @var array<int,array<string,mixed>> $activity
 * @var array<int,array<string,mixed>> $topEvents
 * @var int $days
 */
use function DedicatedCart\Support\url;
$this->layout('admin.layouts.admin', ['title' => 'Analytics', 'active' => 'analytics']);
$p = $stats['revenue_prefix'] ?? '';
$series = $stats['revenue_series'] ?? [];
$maxRev = 0.0;
foreach ($series as $row) { $maxRev = max($maxRev, (float) $row['total']); }
?>
<?php $this->section('content'); ?>
<div class="mb-4 flex items-center gap-2 text-sm">
    <span class="text-slate-400">Period:</span>
    <?php foreach ([7, 30, 90, 365] as $d): ?>
        <a href="<?= $this->e(url('admin/analytics?days=' . $d)) ?>" class="rounded-lg px-3 py-1 <?= $days === $d ? 'bg-brand-600 text-white' : 'hover:bg-slate-100 dark:hover:bg-slate-800' ?>"><?= $d ?>d</a>
    <?php endforeach; ?>
</div>

<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <?php foreach ([
        ['Revenue', $p . number_format((float) $stats['revenue'], 2)],
        ['Paid invoices', (string) $stats['paid_invoices']],
        ['Avg order value', $p . number_format((float) $stats['aov'], 2)],
        ['Conversion rate', $stats['conversion_rate'] . '%'],
    ] as $c): ?>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
            <div class="text-xs font-semibold uppercase tracking-wide text-slate-400"><?= $this->e($c[0]) ?></div>
            <div class="mt-2 text-2xl font-extrabold"><?= $this->e($c[1]) ?></div>
        </div>
    <?php endforeach; ?>
</div>

<div class="mt-6 grid gap-4 lg:grid-cols-3">
    <!-- Revenue chart (CSS bars) -->
    <div class="lg:col-span-2 rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
        <h3 class="font-bold">Daily revenue</h3>
        <?php if (empty($series)): ?>
            <p class="mt-6 text-center text-sm text-slate-400">No paid revenue in this period yet.</p>
        <?php else: ?>
            <div class="mt-6 flex h-48 items-end gap-1">
                <?php foreach ($series as $row): $h = $maxRev > 0 ? max(4, (int) round(((float) $row['total'] / $maxRev) * 100)) : 4; ?>
                    <div class="group relative flex-1" title="<?= $this->e($row['date'] . ': ' . number_format((float) $row['total'], 2)) ?>">
                        <div class="rounded-t bg-brand-500/80 transition group-hover:bg-brand-600" style="height: <?= $h ?>%"></div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Conversion funnel -->
    <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
        <h3 class="font-bold">Cart funnel</h3>
        <dl class="mt-4 space-y-3 text-sm">
            <div class="flex justify-between"><dt class="text-slate-400">Active carts</dt><dd class="font-semibold"><?= (int) $stats['carts_active'] ?></dd></div>
            <div class="flex justify-between"><dt class="text-slate-400">Abandoned</dt><dd class="font-semibold text-amber-600"><?= (int) $stats['carts_abandoned'] ?></dd></div>
            <div class="flex justify-between"><dt class="text-slate-400">Converted</dt><dd class="font-semibold text-emerald-600"><?= (int) $stats['carts_converted'] ?></dd></div>
        </dl>
    </div>
</div>

<div class="mt-6 grid gap-4 lg:grid-cols-3">
    <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
        <h3 class="font-bold">Top events</h3>
        <ul class="mt-3 space-y-2 text-sm">
            <?php foreach ($topEvents as $e): ?>
                <li class="flex justify-between"><span class="text-slate-500"><?= $this->e((string) $e['event_type']) ?></span><span class="font-semibold"><?= (int) $e['c'] ?></span></li>
            <?php endforeach; ?>
            <?php if (empty($topEvents)): ?><li class="text-slate-400">No activity yet.</li><?php endif; ?>
        </ul>
    </div>
    <div class="lg:col-span-2 rounded-2xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
        <div class="border-b border-slate-200 px-6 py-4 dark:border-slate-800"><h3 class="font-bold">Recent activity</h3></div>
        <div class="max-h-80 overflow-y-auto">
            <table class="w-full text-sm">
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    <?php foreach ($activity as $a): ?>
                        <tr><td class="px-6 py-2 font-medium"><?= $this->e((string) $a['event_type']) ?></td><td class="px-6 py-2 text-right text-xs text-slate-400"><?= $this->e((string) $a['created_at']) ?></td></tr>
                    <?php endforeach; ?>
                    <?php if (empty($activity)): ?><tr><td class="px-6 py-6 text-center text-slate-400">No activity logged.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php $this->endSection(); ?>
