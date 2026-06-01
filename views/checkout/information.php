<?php
/**
 * @var \DedicatedCart\Core\View $this
 * @var array<string,mixed> $summary
 * @var array<string,mixed>|null $client
 */
use function DedicatedCart\Support\url;
use function DedicatedCart\Support\old;
$this->layout('layouts.app', ['title' => 'Checkout']);
?>
<?php $this->section('content'); ?>
<div class="mx-auto max-w-5xl px-4 py-10 sm:px-6 lg:px-8">
    <h1 class="text-2xl font-extrabold tracking-tight">Checkout</h1>
    <div class="mt-6"><?= $this->partial('checkout.partials.steps', ['step' => 1]) ?></div>

    <div class="grid gap-8 lg:grid-cols-[1fr_340px]">
        <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
            <h2 class="text-lg font-bold">Your details</h2>

            <?php if (!$client): ?>
                <p class="mt-1 text-sm text-slate-500">Already have an account?
                    <a href="<?= $this->e(url('login')) ?>" class="font-semibold text-brand-600 hover:underline">Sign in</a>
                </p>
            <?php endif; ?>

            <form method="post" action="<?= $this->e(url('checkout/information')) ?>" class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2">
                <input type="hidden" name="_token" value="<?= $this->e($csrf_token ?? '') ?>">
                <div>
                    <label class="text-sm font-medium">First name</label>
                    <input type="text" name="firstname" required value="<?= $this->e((string) ($client['firstname'] ?? old('firstname'))) ?>" class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                </div>
                <div>
                    <label class="text-sm font-medium">Last name</label>
                    <input type="text" name="lastname" required value="<?= $this->e((string) ($client['lastname'] ?? old('lastname'))) ?>" class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                </div>
                <div class="sm:col-span-2">
                    <label class="text-sm font-medium">Email</label>
                    <input type="email" name="email" required <?= $client ? 'readonly' : '' ?> value="<?= $this->e((string) ($client['email'] ?? old('email'))) ?>" class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm <?= $client ? 'bg-slate-100 dark:bg-slate-800/60' : '' ?> dark:border-slate-700 dark:bg-slate-800">
                </div>
                <div>
                    <label class="text-sm font-medium">Phone</label>
                    <input type="tel" name="phonenumber" required value="<?= $this->e((string) ($client['phonenumber'] ?? old('phonenumber'))) ?>" class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                </div>
                <div>
                    <label class="text-sm font-medium">Company <span class="text-slate-400">(optional)</span></label>
                    <input type="text" name="companyname" value="<?= $this->e((string) ($client['companyname'] ?? old('companyname'))) ?>" class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                </div>

                <?php if (!$client): ?>
                    <div class="sm:col-span-2 rounded-xl bg-slate-50 p-4 dark:bg-slate-800/50">
                        <p class="text-xs text-slate-500">We'll create your account so you can manage your servers and invoices.</p>
                        <div class="mt-3 grid gap-4 sm:grid-cols-2">
                            <div>
                                <label class="text-sm font-medium">Create password</label>
                                <input type="password" name="password" required minlength="8" class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                            </div>
                            <div>
                                <label class="text-sm font-medium">Country</label>
                                <select name="country" class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                                    <?php foreach (['IN' => 'India', 'US' => 'United States', 'GB' => 'United Kingdom', 'AU' => 'Australia', 'AE' => 'UAE', 'SG' => 'Singapore', 'DE' => 'Germany'] as $c => $n): ?>
                                        <option value="<?= $c ?>"><?= $this->e($n) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="sm:col-span-2">
                    <button type="submit" class="w-full rounded-xl bg-brand-600 px-4 py-3 text-sm font-semibold text-white hover:bg-brand-700">Continue to billing</button>
                </div>
            </form>
        </div>

        <?= $this->partial('checkout.partials.summary', ['summary' => $summary]) ?>
    </div>
</div>
<?php $this->endSection(); ?>
