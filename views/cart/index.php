<?php
/**
 * @var \DedicatedCart\Core\View $this
 * @var array<string,mixed> $summary
 * @var string|null $promo
 */
use function DedicatedCart\Support\url;
$this->layout('layouts.app', ['title' => 'Your Cart']);
$items = $summary['items'] ?? [];
$f = $summary['formatted'] ?? [];
?>
<?php $this->section('content'); ?>
<div class="mx-auto max-w-6xl px-4 py-10 sm:px-6 lg:px-8">
    <h1 class="text-3xl font-extrabold tracking-tight">Your Cart</h1>

    <?php if (empty($items)): ?>
        <div class="mt-8 rounded-2xl border border-dashed border-slate-300 p-12 text-center dark:border-slate-700">
            <p class="text-slate-500">Your cart is empty.</p>
            <a href="<?= $this->e(url('servers')) ?>" class="mt-4 inline-block rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-brand-700">Browse servers</a>
        </div>
    <?php else: ?>
    <div class="mt-8 grid gap-8 lg:grid-cols-[1fr_360px]">
        <!-- Items -->
        <div class="space-y-4">
            <?php foreach ($items as $item): ?>
                <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <h3 class="text-lg font-bold"><?= $this->e($item['name']) ?></h3>
                            <p class="text-xs text-slate-400"><?= $this->e($item['billing_cycle_label']) ?> billing<?= !empty($item['domain']) ? ' · ' . $this->e($item['domain']) : '' ?></p>
                        </div>
                        <button type="button" data-remove-item="<?= $this->e($item['line_id']) ?>" class="rounded-lg p-1.5 text-slate-400 transition hover:bg-rose-50 hover:text-rose-600" aria-label="Remove">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <dl class="mt-3 space-y-1 text-sm text-slate-500">
                        <?php foreach (['cpu', 'ram', 'storage'] as $k): ?>
                            <?php if (!empty($item['specs'][$k])): ?>
                                <div class="flex gap-2"><dt class="w-20 text-slate-400"><?= $this->e(strtoupper($k)) ?></dt><dd><?= $this->e($item['specs'][$k]) ?></dd></div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </dl>

                    <?php if (!empty($item['config_options'])): ?>
                        <div class="mt-3 border-t border-dashed border-slate-200 pt-3 dark:border-slate-700">
                            <div class="text-xs font-semibold uppercase tracking-wide text-slate-400">Add-ons</div>
                            <ul class="mt-2 space-y-1 text-sm">
                                <?php foreach ($item['config_options'] as $co): ?>
                                    <li class="flex justify-between">
                                        <span class="text-slate-500"><?= $this->e($co['group'] . ' · ' . $co['name']) ?></span>
                                        <span class="font-medium"><?= $this->e($summary['currency']['prefix'] . number_format((float) $co['recurring'], 2)) ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <div class="mt-4 flex items-center justify-between border-t border-slate-100 pt-4 dark:border-slate-800">
                        <a href="<?= $this->e(url('servers/' . $item['product_id'])) ?>" class="text-xs font-medium text-brand-600 hover:underline">Edit configuration</a>
                        <div class="text-right">
                            <div class="text-xs text-slate-400">Due today</div>
                            <div class="text-lg font-extrabold"><?= $this->e($item['formatted_first']) ?></div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- Summary -->
        <aside class="lg:sticky lg:top-20 lg:self-start">
            <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
                <h2 class="text-lg font-bold">Summary</h2>

                <form data-promo-form class="mt-4 flex gap-2">
                    <input type="text" name="promo_code" value="<?= $this->e((string) ($promo ?? '')) ?>" placeholder="Promo code"
                        class="min-w-0 flex-1 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800">
                    <button type="submit" class="rounded-lg border border-slate-300 px-4 text-sm font-semibold dark:border-slate-700">Apply</button>
                </form>

                <dl class="mt-5 space-y-3 text-sm">
                    <div class="flex justify-between"><dt class="text-slate-500">Subtotal</dt><dd><?= $this->e($f['items_total'] ?? '') ?></dd></div>
                    <?php if (($summary['discount_amount'] ?? 0) > 0): ?>
                        <div class="flex justify-between text-emerald-600"><dt>Discount<?= !empty($summary['promo']['code']) ? ' (' . $this->e($summary['promo']['code']) . ')' : '' ?></dt><dd>-<?= $this->e($f['discount'] ?? '') ?></dd></div>
                    <?php endif; ?>
                    <?php if (($summary['tax_total'] ?? 0) > 0): ?>
                        <div class="flex justify-between"><dt class="text-slate-500"><?= $this->e($summary['tax_name'] ?: 'Tax') ?> (<?= rtrim(rtrim((string) $summary['tax_rate'], '0'), '.') ?>%)</dt><dd><?= $this->e($f['tax'] ?? '') ?></dd></div>
                    <?php endif; ?>
                    <div class="flex justify-between border-t border-slate-200 pt-3 text-base font-extrabold dark:border-slate-700">
                        <dt>Total due today</dt><dd class="text-brand-600"><?= $this->e($f['total'] ?? '') ?></dd>
                    </div>
                </dl>

                <a href="<?= $this->e(url('checkout/information')) ?>" class="mt-6 block w-full rounded-xl bg-brand-600 px-4 py-3 text-center text-sm font-semibold text-white shadow-lg shadow-brand-600/30 transition hover:bg-brand-700">
                    Proceed to checkout
                </a>
                <a href="<?= $this->e(url('servers')) ?>" class="mt-3 block text-center text-xs text-slate-400 hover:text-brand-600">Continue shopping</a>
            </div>
        </aside>
    </div>
    <?php endif; ?>
</div>
<?php $this->endSection(); ?>
