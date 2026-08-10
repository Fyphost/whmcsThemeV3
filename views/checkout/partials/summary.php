<?php
/**
 * @var \DedicatedCart\Core\View $this
 * @var array<string,mixed> $summary
 */
$items = $summary['items'] ?? [];
$f = $summary['formatted'] ?? [];
$cur = $summary['currency'] ?? ['prefix' => ''];
$zeroFmt = ($cur['prefix'] ?? '') . '0' . ($cur['suffix'] ?? '');
?>
<aside class="lg:sticky lg:top-20 lg:self-start">
    <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
        <h2 class="text-lg font-bold">Your Plan</h2>
        <ul class="mt-4 space-y-3">
            <?php foreach ($items as $item): ?>
                <?php if (empty($item['is_domain'])): ?>
                <li class="flex justify-between gap-3 text-sm">
                    <div class="min-w-0">
                        <div class="font-medium"><?= $this->e($item['name']) ?></div>
                        <div class="text-xs text-slate-400"><?= $this->e($item['billing_cycle_label']) ?></div>
                    </div>
                    <div class="whitespace-nowrap font-semibold"><?= $this->e($item['formatted_first_excl_domain'] ?? $item['formatted_first']) ?></div>
                </li>
                <?php endif; ?>
                <?php if (!empty($item['domain'])): ?>
                <li class="flex justify-between gap-3 text-sm">
                    <div class="min-w-0">
                        <div class="flex items-center gap-1.5 font-medium <?= !empty($item['domain_is_free']) ? 'text-emerald-600' : '' ?>">
                            <svg class="h-3.5 w-3.5 flex-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a15 15 0 010 18M12 3a15 15 0 000 18"/></svg>
                            <?php if (!empty($item['domain_is_free'])): ?>
                                Free domain for 1 year
                            <?php else: ?>
                                Domain · <?= $this->e(strtolower((string) ($item['billing_cycle_label'] ?? '1 year'))) ?>
                            <?php endif; ?>
                        </div>
                        <div class="break-all text-xs text-slate-400"><?= $this->e($item['domain']) ?></div>
                        <?php if (!empty($item['id_protection']['requested'])): ?>
                            <div class="text-xs <?= !empty($item['id_protection']['free']) ? 'font-semibold text-emerald-600' : 'text-slate-400' ?>">
                                Privacy protection<?= !empty($item['id_protection']['free']) ? ' · free' : '' ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="whitespace-nowrap font-semibold <?= !empty($item['domain_is_free']) ? 'text-emerald-600' : '' ?>">
                        <?= !empty($item['domain_is_free']) ? $this->e($zeroFmt) : $this->e($item['formatted_domain'] ?? '') ?>
                    </div>
                </li>
                <?php endif; ?>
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
            <?php if (($summary['savings_total'] ?? 0) > 0): ?>
                <div class="mt-2 flex items-center justify-center gap-1.5 rounded-lg bg-emerald-50 px-3 py-2 text-sm font-bold text-emerald-700 dark:bg-emerald-900/20 dark:text-emerald-300">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M5 13l4 4L19 7"/></svg>
                    You saved <?= $this->e($f['savings'] ?? '') ?> on this order
                </div>
            <?php endif; ?>
        </dl>
    </div>
</aside>
