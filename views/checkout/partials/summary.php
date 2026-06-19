<?php
/**
 * @var \DedicatedCart\Core\View $this
 * @var array<string,mixed> $summary
 */
$items = $summary['items'] ?? [];
$f = $summary['formatted'] ?? [];
$cur = $summary['currency'] ?? ['prefix' => ''];
$savings = (float) ($summary['savings_amount'] ?? 0);
?>
<aside class="lg:sticky lg:top-20 lg:self-start">
    <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
        <h2 class="text-lg font-bold">Order summary</h2>
        <?php if ($savings > 0): ?>
            <div class="mt-3 flex items-center gap-2 rounded-xl bg-emerald-50 p-3 text-sm font-semibold text-emerald-700 dark:bg-emerald-900/20 dark:text-emerald-300">
                <svg class="h-5 w-5 flex-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M9 12l2 2 4-4"/><circle cx="12" cy="12" r="9"/></svg>
                <span>You saved <?= $this->e($f['savings'] ?? '') ?> on this order</span>
            </div>
        <?php endif; ?>
        <ul class="mt-4 space-y-3">
            <?php foreach ($items as $item): ?>
                <li class="flex justify-between gap-3 text-sm">
                    <div>
                        <div class="font-medium"><?= $this->e($item['name']) ?></div>
                        <div class="text-xs text-slate-400"><?= $this->e($item['billing_cycle_label']) ?><?= !empty($item['domain']) ? ' · ' . $this->e($item['domain']) : '' ?></div>
                    </div>
                    <div class="whitespace-nowrap font-semibold"><?= $this->e($item['formatted_first']) ?></div>
                </li>
            <?php endforeach; ?>
        </ul>
        <dl class="mt-5 space-y-2 border-t border-slate-200 pt-4 text-sm dark:border-slate-700">
            <div class="flex justify-between"><dt class="text-slate-500">Subtotal</dt><dd><?= $this->e($f['items_total'] ?? '') ?></dd></div>
            <?php if (($summary['discount_amount'] ?? 0) > 0): ?>
                <div class="flex justify-between text-emerald-600"><dt>Discount</dt><dd>-<?= $this->e($f['discount'] ?? '') ?></dd></div>
            <?php endif; ?>
            <?php if (($summary['tax_total'] ?? 0) > 0): ?>
                <div class="flex justify-between"><dt class="text-slate-500"><?= $this->e($summary['tax_name'] ?: 'Tax') ?></dt><dd><?= $this->e($f['tax'] ?? '') ?></dd></div>
            <?php endif; ?>
            <div class="flex justify-between border-t border-slate-200 pt-2 text-base font-extrabold dark:border-slate-700">
                <dt>Total due today</dt><dd class="text-brand-600"><?= $this->e($f['total'] ?? '') ?></dd>
            </div>
        </dl>
    </div>
</aside>
