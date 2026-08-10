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
$domainCount = (int) ($summary['domain_count'] ?? 0);
$productCount = (int) ($summary['product_count'] ?? count($items));
$orderHeading = $productCount === 0 ? ($domainCount === 1 ? 'Your domain' : 'Your domains') : 'Your order';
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
                <h3 class="text-lg font-bold"><?= $this->e($orderHeading) ?></h3>
                <ul class="mt-4 divide-y divide-slate-100 dark:divide-slate-800">
                    <?php foreach ($items as $item): ?>
                        <?php $isDomain = !empty($item['is_domain']); ?>
                        <li class="py-4">
                            <div class="flex items-start justify-between">
                                <div>
                                    <div class="flex items-center gap-2 font-semibold">
                                        <?php if ($isDomain): ?>
                                            <svg class="h-4 w-4 flex-none text-brand-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a15 15 0 010 18M12 3a15 15 0 000 18"/></svg>
                                        <?php endif; ?>
                                        <span class="break-all"><?= $this->e($item['name']) ?></span>
                                    </div>
                                    <div class="text-xs text-slate-400">
                                        <?php if ($isDomain): ?>
                                            Domain registration · <?= $this->e($item['billing_cycle_label']) ?>
                                        <?php else: ?>
                                            <?= $this->e($item['billing_cycle_label']) ?> billing<?= !empty($item['domain']) ? ' · ' . $this->e($item['domain']) : '' ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="text-right font-semibold"><?= $this->e($item['formatted_first']) ?></div>
                            </div>

                            <?php if ($isDomain): ?>
                                <ul class="mt-2 space-y-1 text-xs text-slate-500">
                                    <?php if (!empty($item['id_protection']['requested'])): ?>
                                        <li class="flex justify-between gap-3">
                                            <span>Domain privacy protection</span>
                                            <span class="<?= !empty($item['id_protection']['free']) ? 'font-semibold text-emerald-600' : '' ?>"><?= $this->e((string) $item['id_protection']['formatted']) ?></span>
                                        </li>
                                    <?php endif; ?>
                                    <li>
                                        Nameservers:
                                        <?php if (($item['nameserver_mode'] ?? 'default') === 'custom' && !empty($item['nameservers'])): ?>
                                            <span class="break-all"><?= $this->e(implode(', ', (array) $item['nameservers'])) ?></span>
                                        <?php else: ?>
                                            our default nameservers
                                        <?php endif; ?>
                                    </li>
                                    <li>
                                        Registrant:
                                        <?php if (!empty($item['use_billing_contact'])): ?>
                                            same as billing address
                                        <?php else: ?>
                                            <?= $this->e(trim(((string) ($item['registrant_contact']['firstname'] ?? '')) . ' ' . ((string) ($item['registrant_contact']['lastname'] ?? '')))) ?>
                                            (<?= $this->e((string) ($item['registrant_contact']['city'] ?? '')) ?>, <?= $this->e((string) ($item['registrant_contact']['country'] ?? '')) ?>)
                                        <?php endif; ?>
                                    </li>
                                </ul>
                            <?php elseif (!empty($item['config_options'])): ?>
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
