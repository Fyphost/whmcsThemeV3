<?php
/**
 * @var \DedicatedCart\Core\View $this
 * @var array<string,mixed> $product
 * @var array<int,array<string,mixed>> $configGroups
 */
use function DedicatedCart\Support\url;

$this->layout('layouts.app', ['title' => $product['name']]);
$specs = $product['specs'] ?? [];
$cycles = $product['pricing']['cycles'] ?? [];
$currency = $product['pricing']['currency'] ?? ['prefix' => '', 'suffix' => ''];
?>
<?php $this->section('content'); ?>
<div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
    <nav class="mb-6 text-sm text-slate-400">
        <a href="<?= $this->e(url('servers')) ?>" class="hover:text-brand-600">Dedicated Servers</a>
        <span class="mx-2">/</span>
        <span class="text-slate-600 dark:text-slate-300"><?= $this->e($product['name']) ?></span>
    </nav>

    <form data-configurator data-add-to-cart data-product-id="<?= (int) $product['id'] ?>" data-redirect="cart"
          class="grid gap-8 lg:grid-cols-[1fr_360px]">

        <!-- Configuration -->
        <div class="space-y-6">
            <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
                <h1 class="text-2xl font-extrabold tracking-tight"><?= $this->e($product['name']) ?></h1>
                <?php if (!empty($product['description'])): ?>
                    <div class="prose prose-sm mt-2 max-w-none text-slate-500 dark:text-slate-400"><?= $product['description'] ?></div>
                <?php endif; ?>

                <div class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-3">
                    <?php foreach (['cpu' => 'CPU', 'ram' => 'RAM', 'storage' => 'Storage', 'bandwidth' => 'Bandwidth', 'location' => 'Location'] as $key => $label): ?>
                        <?php if (!empty($specs[$key])): ?>
                            <div class="rounded-xl bg-slate-50 p-3 dark:bg-slate-800/60">
                                <div class="text-[11px] font-semibold uppercase tracking-wide text-slate-400"><?= $this->e($label) ?></div>
                                <div class="mt-0.5 text-sm font-medium"><?= $this->e($specs[$key]) ?></div>
                            </div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Billing cycle -->
            <?php if (!empty($cycles)): ?>
            <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
                <h2 class="text-sm font-semibold uppercase tracking-wide text-slate-400">Billing Cycle</h2>
                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                    <?php $first = true; foreach ($cycles as $key => $cycle): ?>
                        <label class="flex cursor-pointer items-center justify-between rounded-xl border border-slate-200 px-4 py-3 transition has-[:checked]:border-brand-500 has-[:checked]:bg-brand-50 dark:border-slate-700 dark:has-[:checked]:bg-brand-900/20">
                            <span class="flex items-center gap-3">
                                <input type="radio" name="billing_cycle" value="<?= $this->e($key) ?>" <?= $first ? 'checked' : '' ?> class="text-brand-600 focus:ring-brand-500">
                                <span class="text-sm font-medium"><?= $this->e($cycle['label']) ?></span>
                            </span>
                            <span class="text-sm font-semibold"><?= $this->e($currency['prefix'] . number_format((float) $cycle['amount'], 2) . $currency['suffix']) ?></span>
                        </label>
                    <?php $first = false; endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- Configurable options -->
            <?php foreach ($configGroups as $group): ?>
                <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
                    <h2 class="text-sm font-semibold uppercase tracking-wide text-slate-400"><?= $this->e($group['name']) ?></h2>
                    <div class="mt-4 space-y-5">
                        <?php foreach ($group['options'] as $option): ?>
                            <div>
                                <div class="mb-2 flex items-center justify-between">
                                    <label class="text-sm font-medium"><?= $this->e($option['name']) ?></label>
                                </div>
                                <?= $this->partial('products.partials.option', ['option' => $option, 'currency' => $currency]) ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- Sticky summary -->
        <aside class="lg:sticky lg:top-20 lg:self-start">
            <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                <h2 class="text-lg font-bold">Order Summary</h2>
                <dl class="mt-5 space-y-3 text-sm">
                    <div class="flex items-center justify-between">
                        <dt class="text-slate-500">Recurring (<span data-price-cycle>—</span>)</dt>
                        <dd class="font-semibold" data-price-recurring>—</dd>
                    </div>
                    <div class="flex items-center justify-between border-t border-dashed border-slate-200 pt-3 dark:border-slate-700">
                        <dt class="font-semibold">Due today</dt>
                        <dd class="text-xl font-extrabold text-brand-600" data-price-first>—</dd>
                    </div>
                </dl>

                <div class="mt-5">
                    <label class="text-xs font-semibold uppercase tracking-wide text-slate-400">Hostname (optional)</label>
                    <input type="text" name="domain" placeholder="server.yourdomain.com"
                        class="mt-2 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800">
                </div>

                <button type="submit" class="mt-5 flex w-full items-center justify-center gap-2 rounded-xl bg-brand-600 px-4 py-3 text-sm font-semibold text-white shadow-lg shadow-brand-600/30 transition hover:bg-brand-700">
                    Add to cart
                </button>
                <p class="mt-3 text-center text-xs text-slate-400">Secure checkout &middot; Pay with Razorpay or PayPal</p>
            </div>
        </aside>
    </form>
</div>
<?php $this->endSection(); ?>
