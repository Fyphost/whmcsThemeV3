<?php
/**
 * @var \DedicatedCart\Core\View $this
 * @var array<string,string> $countries
 */
use function DedicatedCart\Support\url;
use function DedicatedCart\Support\old;
$this->layout('layouts.app', ['title' => 'Create account']);
?>
<?php $this->section('content'); ?>
<div class="mx-auto max-w-xl px-4 py-12">
    <div class="rounded-2xl border border-slate-200 bg-white p-8 shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <h1 class="text-2xl font-extrabold tracking-tight">Create your account</h1>
        <p class="mt-1 text-sm text-slate-500">It only takes a minute. Your details are stored securely in WHMCS.</p>

        <form method="post" action="<?= $this->e(url('register')) ?>" class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2">
            <input type="hidden" name="_token" value="<?= $this->e($csrf_token ?? '') ?>">

            <div>
                <label class="text-sm font-medium">First name</label>
                <input type="text" name="firstname" value="<?= $this->e((string) old('firstname')) ?>" required class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
            </div>
            <div>
                <label class="text-sm font-medium">Last name</label>
                <input type="text" name="lastname" value="<?= $this->e((string) old('lastname')) ?>" required class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
            </div>
            <div class="sm:col-span-2">
                <label class="text-sm font-medium">Email address</label>
                <input type="email" name="email" value="<?= $this->e((string) old('email')) ?>" required class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
            </div>
            <div class="sm:col-span-2">
                <label class="text-sm font-medium">Company <span class="text-slate-400">(optional)</span></label>
                <input type="text" name="companyname" value="<?= $this->e((string) old('companyname')) ?>" class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
            </div>
            <div>
                <label class="text-sm font-medium">Phone</label>
                <input type="tel" name="phonenumber" value="<?= $this->e((string) old('phonenumber')) ?>" required class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
            </div>
            <div>
                <label class="text-sm font-medium">Country</label>
                <select name="country" class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                    <?php foreach (\DedicatedCart\Support\countries() as $code => $name): ?>
                        <option value="<?= $this->e($code) ?>" <?= ((string) old('country', 'IN') === $code) ? 'selected' : '' ?>><?= $this->e($name) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="text-sm font-medium">Password</label>
                <input type="password" name="password" required minlength="8" class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
            </div>
            <div>
                <label class="text-sm font-medium">Confirm password</label>
                <input type="password" name="password2" required minlength="8" class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
            </div>

            <div class="sm:col-span-2">
                <button type="submit" class="w-full rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-lg shadow-brand-600/30 transition hover:bg-brand-700">Create account &amp; continue</button>
            </div>
        </form>

        <p class="mt-6 text-center text-sm text-slate-500">
            Already have an account? <a href="<?= $this->e(url('login')) ?>" class="font-semibold text-brand-600 hover:underline">Sign in</a>
        </p>
    </div>
</div>
<?php $this->endSection(); ?>
