<?php
/**
 * @var \DedicatedCart\Core\View $this
 * @var array<string,mixed> $summary
 * @var array<string,mixed>|null $client
 */
use function DedicatedCart\Support\url;
use function DedicatedCart\Support\old;
$this->layout('layouts.app', ['title' => 'Billing address']);
$client = $client ?? [];
?>
<?php $this->section('content'); ?>
<div class="mx-auto max-w-5xl px-4 py-10 sm:px-6 lg:px-8">
    <h1 class="text-2xl font-extrabold tracking-tight">Checkout</h1>
    <div class="mt-6"><?= $this->partial('checkout.partials.steps', ['step' => 2]) ?></div>

    <div class="grid gap-8 lg:grid-cols-[1fr_340px]">
        <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
            <h2 class="text-lg font-bold">Billing address</h2>
            <p class="mt-1 text-sm text-slate-500">Used on your invoices and for tax calculation.</p>

            <form method="post" action="<?= $this->e(url('checkout/billing')) ?>" class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2">
                <input type="hidden" name="_token" value="<?= $this->e($csrf_token ?? '') ?>">
                <div class="sm:col-span-2">
                    <label class="text-sm font-medium">Address line 1</label>
                    <input type="text" name="address1" required value="<?= $this->e((string) ($client['address1'] ?? old('address1'))) ?>" class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                </div>
                <div class="sm:col-span-2">
                    <label class="text-sm font-medium">Address line 2 <span class="text-slate-400">(optional)</span></label>
                    <input type="text" name="address2" value="<?= $this->e((string) ($client['address2'] ?? old('address2'))) ?>" class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                </div>
                <div>
                    <label class="text-sm font-medium">City</label>
                    <input type="text" name="city" required value="<?= $this->e((string) ($client['city'] ?? old('city'))) ?>" class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                </div>
                <div>
                    <label class="text-sm font-medium">State / Region</label>
                    <input type="text" name="state" required value="<?= $this->e((string) ($client['state'] ?? old('state'))) ?>" class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                </div>
                <div>
                    <label class="text-sm font-medium">Postal code</label>
                    <input type="text" name="postcode" required value="<?= $this->e((string) ($client['postcode'] ?? old('postcode'))) ?>" class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                </div>
                <div>
                    <label class="text-sm font-medium">Country</label>
                    <select name="country" class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                        <?php $sel = (string) ($client['country'] ?? old('country', 'IN')); ?>
                        <?php foreach (['IN' => 'India', 'US' => 'United States', 'GB' => 'United Kingdom', 'CA' => 'Canada', 'AU' => 'Australia', 'AE' => 'UAE', 'SG' => 'Singapore', 'DE' => 'Germany', 'FR' => 'France', 'NL' => 'Netherlands'] as $c => $n): ?>
                            <option value="<?= $c ?>" <?= $sel === $c ? 'selected' : '' ?>><?= $this->e($n) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="flex items-center justify-between sm:col-span-2">
                    <a href="<?= $this->e(url('checkout/information')) ?>" class="text-sm text-slate-400 hover:text-brand-600">&larr; Back</a>
                    <button type="submit" class="rounded-xl bg-brand-600 px-6 py-3 text-sm font-semibold text-white hover:bg-brand-700">Continue to review</button>
                </div>
            </form>
        </div>

        <?= $this->partial('checkout.partials.summary', ['summary' => $summary]) ?>
    </div>
</div>
<?php $this->endSection(); ?>
