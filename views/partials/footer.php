<?php
/** @var \DedicatedCart\Core\View $this */
use function DedicatedCart\Support\config;
use function DedicatedCart\Support\url;
$appName = (string) config('app.name', 'Dedicated Servers');
?>
<footer class="mt-20 border-t border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
    <div class="mx-auto grid max-w-7xl gap-8 px-4 py-12 sm:px-6 md:grid-cols-4 lg:px-8">
        <div class="md:col-span-2">
            <div class="flex items-center gap-2 text-lg font-extrabold">
                <span class="grid h-8 w-8 place-items-center rounded-lg bg-brand-600 text-white">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="6" rx="1"/><rect x="3" y="14" width="18" height="6" rx="1"/></svg>
                </span>
                <?= $this->e($appName) ?>
            </div>
            <p class="mt-3 max-w-sm text-sm text-slate-500 dark:text-slate-400">
                Enterprise-grade dedicated servers with transparent pricing, instant provisioning and 24/7 expert support.
            </p>
        </div>
        <div>
            <h4 class="text-sm font-semibold uppercase tracking-wide text-slate-400">Products</h4>
            <ul class="mt-3 space-y-2 text-sm text-slate-600 dark:text-slate-300">
                <li><a class="hover:text-brand-600" href="<?= $this->e(url('servers')) ?>">Dedicated Servers</a></li>
                <li><a class="hover:text-brand-600" href="<?= $this->e(url('compare')) ?>">Compare Plans</a></li>
                <li><a class="hover:text-brand-600" href="<?= $this->e(url('cart')) ?>">Cart</a></li>
            </ul>
        </div>
        <div>
            <h4 class="text-sm font-semibold uppercase tracking-wide text-slate-400">Account</h4>
            <ul class="mt-3 space-y-2 text-sm text-slate-600 dark:text-slate-300">
                <li><a class="hover:text-brand-600" href="<?= $this->e(url('login')) ?>">Sign in</a></li>
                <li><a class="hover:text-brand-600" href="<?= $this->e(url('register')) ?>">Create account</a></li>
                <li><a class="hover:text-brand-600" href="<?= $this->e(url('password/reset')) ?>">Reset password</a></li>
            </ul>
        </div>
    </div>
    <div class="border-t border-slate-200 py-6 text-center text-xs text-slate-400 dark:border-slate-800">
        &copy; <?= date('Y') ?> <?= $this->e($appName) ?>. Powered by WHMCS billing automation.
    </div>
</footer>
<style>[x-cloak]{display:none!important}</style>
