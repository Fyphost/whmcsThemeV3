<?php
/** @var \DedicatedCart\Core\View $this */
use function DedicatedCart\Support\url;
use function DedicatedCart\Support\old;
$this->layout('layouts.app', ['title' => 'Sign in']);
?>
<?php $this->section('content'); ?>
<div class="mx-auto flex max-w-md flex-col px-4 py-16">
    <div class="rounded-2xl border border-slate-200 bg-white p-8 shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <h1 class="text-2xl font-extrabold tracking-tight">Welcome back</h1>
        <p class="mt-1 text-sm text-slate-500">Sign in to continue your order.</p>

        <form method="post" action="<?= $this->e(url('login')) ?>" class="mt-6 space-y-4">
            <input type="hidden" name="_token" value="<?= $this->e($csrf_token ?? '') ?>">
            <div>
                <label class="text-sm font-medium">Email address</label>
                <input type="email" name="email" value="<?= $this->e((string) old('email')) ?>" required autofocus
                    class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm focus:border-brand-500 focus:ring-brand-500 dark:border-slate-700 dark:bg-slate-800">
            </div>
            <div>
                <div class="flex items-center justify-between">
                    <label class="text-sm font-medium">Password</label>
                    <a href="<?= $this->e(url('password/reset')) ?>" class="text-xs text-brand-600 hover:underline">Forgot password?</a>
                </div>
                <input type="password" name="password" required
                    class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm focus:border-brand-500 focus:ring-brand-500 dark:border-slate-700 dark:bg-slate-800">
            </div>
            <button type="submit" class="w-full rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-lg shadow-brand-600/30 transition hover:bg-brand-700">Sign in</button>
        </form>

        <p class="mt-6 text-center text-sm text-slate-500">
            New here? <a href="<?= $this->e(url('register')) ?>" class="font-semibold text-brand-600 hover:underline">Create an account</a>
        </p>
    </div>
</div>
<?php $this->endSection(); ?>
