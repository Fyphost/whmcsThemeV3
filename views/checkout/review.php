<?php
/**
 * @var \DedicatedCart\Core\View $this
 * @var array<string,mixed> $summary
 * @var array<string,mixed>|null $client
 */
use function DedicatedCart\Support\url;
$this->layout('layouts.app', ['title' => 'Review order']);
$client = $client ?? [];
$items = $summary['items'] ?? [];
$cur = $summary['currency'] ?? ['prefix' => ''];
?>
<?php $this->section('content'); ?>
<div class="mx-auto max-w-5xl px-4 py-10 sm:px-6 lg:px-8">
    <h1 class="text-2xl font-extrabold tracking-tight">Checkout</h1>
    <div class="mt-6"><?= $this->partial('checkout.partials.steps', ['step' => 3]) ?></div>

    <div class="grid gap-8 lg:grid-cols-[1fr_340px]">
        <div class="space-y-6">
            <!-- Customer + billing -->
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                    <div class="flex items-center justify-between">
                        <h3 class="text-sm font-semibold uppercase tracking-wide text-slate-400">Customer</h3>
                        <a href="<?= $this->e(url('checkout/information')) ?>" class="text-xs text-brand-600 hover:underline">Edit</a>
                    </div>
                    <p class="mt-2 text-sm font-medium"><?= $this->e(($client['firstname'] ?? '') . ' ' . ($client['lastname'] ?? '')) ?></p>
                    <p class="text-sm text-slate-500"><?= $this->e($client['email'] ?? '') ?></p>
                    <p class="text-sm text-slate-500"><?= $this->e($client['phonenumber'] ?? '') ?></p>
                </div>
                <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                    <div class="flex items-center justify-between">
                        <h3 class="text-sm font-semibold uppercase tracking-wide text-slate-400">Billing address</h3>
                        <a href="<?= $this->e(url('checkout/billing')) ?>" class="text-xs text-brand-600 hover:underline">Edit</a>
                    </div>
                    <p class="mt-2 text-sm text-slate-500">
                        <?= $this->e($client['address1'] ?? '') ?><br>
                        <?= $this->e(trim(($client['city'] ?? '') . ', ' . ($client['state'] ?? '') . ' ' . ($client['postcode'] ?? ''))) ?><br>
                        <?= $this->e($client['country'] ?? '') ?>
                    </p>
                </div>
            </div>

            <!-- Items -->
            <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
                <h3 class="text-lg font-bold">Your servers</h3>
                <ul class="mt-4 divide-y divide-slate-100 dark:divide-slate-800">
                    <?php foreach ($items as $item): ?>
                        <li class="py-4">
                            <div class="flex items-start justify-between">
                                <div>
                                    <div class="font-semibold"><?= $this->e($item['name']) ?></div>
                                    <div class="text-xs text-slate-400"><?= $this->e($item['billing_cycle_label']) ?> billing<?= !empty($item['domain']) ? ' · ' . $this->e($item['domain']) : '' ?></div>
                                </div>
                                <div class="text-right font-semibold"><?= $this->e($item['formatted_first']) ?></div>
                            </div>
                            <?php if (!empty($item['config_options'])): ?>
                                <ul class="mt-2 space-y-1 text-xs text-slate-500">
                                    <?php foreach ($item['config_options'] as $co): ?>
                                        <li class="flex justify-between"><span><?= $this->e($co['group'] . ' · ' . $co['name']) ?></span><span><?= $this->e($cur['prefix'] . number_format((float) $co['recurring'], 2)) ?></span></li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <form method="post" action="<?= $this->e(url('checkout/review')) ?>">
                <input type="hidden" name="_token" value="<?= $this->e($csrf_token ?? '') ?>">
                <input type="hidden" name="gateway" value="razorpay">
                <div class="flex items-center justify-between">
                    <a href="<?= $this->e(url('checkout/billing')) ?>" class="text-sm text-slate-400 hover:text-brand-600">&larr; Back</a>
                    <button type="submit" class="rounded-xl bg-brand-600 px-6 py-3 text-sm font-semibold text-white shadow-lg shadow-brand-600/30 hover:bg-brand-700">Place order &amp; pay</button>
                </div>
            </form>
        </div>

        <?= $this->partial('checkout.partials.summary', ['summary' => $summary]) ?>
    </div>
</div>
<?php $this->endSection(); ?>
