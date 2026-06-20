<?php
/** @var \DedicatedCart\Core\View $this */
use function DedicatedCart\Support\config;
use function DedicatedCart\Support\url;
$appName = (string) config('app.name', 'Dedicated Servers');
$catalog = (string) config('catalog.url', '');
$year = date('Y');
?>
<footer class="mt-24 border-t border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-950">
    <div class="mx-auto max-w-7xl px-4 py-14 sm:px-6 lg:px-8">
        <div class="grid gap-10 lg:grid-cols-12">
            <!-- Brand -->
            <div class="lg:col-span-4">
                <a href="<?= $this->e($catalog ?: url('/')) ?>" class="inline-flex items-center">
                    <img src="https://www.fyphost.com/wp-content/uploads/2025/05/cropped-20250506_170831_00006.png"
                         alt="<?= $this->e($appName) ?>" class="h-9 w-auto" loading="lazy" decoding="async">
                </a>
                <p class="mt-4 max-w-xs text-sm leading-relaxed text-slate-500 dark:text-slate-400">
                    Dedicated &amp; cloud servers with instant provisioning, transparent pricing and round-the-clock human support.
                </p>
                <div class="mt-5 flex items-center gap-3">
                    <a href="https://www.fyphost.com" target="_blank" rel="noopener" aria-label="Website" class="grid h-9 w-9 place-items-center rounded-lg border border-slate-200 text-slate-500 transition hover:border-brand-400 hover:text-brand-600 dark:border-slate-700">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a15 15 0 010 18M12 3a15 15 0 000 18"/></svg>
                    </a>
                    <a href="mailto:support@fyphost.com" aria-label="Email" class="grid h-9 w-9 place-items-center rounded-lg border border-slate-200 text-slate-500 transition hover:border-brand-400 hover:text-brand-600 dark:border-slate-700">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path d="M3 8l9 6 9-6M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                    </a>
                </div>
            </div>

            <!-- Link columns -->
            <div class="grid grid-cols-2 gap-8 sm:grid-cols-3 lg:col-span-8">
                <div>
                    <h4 class="text-xs font-bold uppercase tracking-wider text-slate-400">Products</h4>
                    <ul class="mt-4 space-y-2.5 text-sm text-slate-600 dark:text-slate-300">
                        <li><a class="transition hover:text-brand-600" href="<?= $this->e(url('servers')) ?>">Dedicated Servers</a></li>
                        <li><a class="transition hover:text-brand-600" href="<?= $this->e(url('compare')) ?>">Compare Plans</a></li>
                        <li><a class="transition hover:text-brand-600" href="<?= $this->e(url('cart')) ?>">Your Cart</a></li>
                    </ul>
                </div>
                <div>
                    <h4 class="text-xs font-bold uppercase tracking-wider text-slate-400">Account</h4>
                    <ul class="mt-4 space-y-2.5 text-sm text-slate-600 dark:text-slate-300">
                        <li><a class="transition hover:text-brand-600" href="<?= $this->e(url('sso/whmcs') . '?goto=' . rawurlencode('clientarea.php?action=orders')) ?>">My Orders</a></li>
                        <li><a class="transition hover:text-brand-600" href="<?= $this->e(url('login')) ?>">Sign in</a></li>
                        <li><a class="transition hover:text-brand-600" href="<?= $this->e(url('register')) ?>">Create account</a></li>
                        <li><a class="transition hover:text-brand-600" href="<?= $this->e(url('password/reset')) ?>">Reset password</a></li>
                    </ul>
                </div>
                <div class="col-span-2 sm:col-span-1">
                    <h4 class="text-xs font-bold uppercase tracking-wider text-slate-400">Support</h4>
                    <ul class="mt-4 space-y-2.5 text-sm text-slate-600 dark:text-slate-300">
                        <li><a class="transition hover:text-brand-600" href="https://www.fyphost.com/contact" target="_blank" rel="noopener">Contact us</a></li>
                        <li><a class="transition hover:text-brand-600" href="mailto:support@fyphost.com">support@fyphost.com</a></li>
                        <li><a class="transition hover:text-brand-600" href="https://www.fyphost.com/terms" target="_blank" rel="noopener">Terms of Service</a></li>
                        <li><a class="transition hover:text-brand-600" href="https://www.fyphost.com/privacy" target="_blank" rel="noopener">Privacy Policy</a></li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <!-- Bottom bar -->
    <div class="border-t border-slate-200 dark:border-slate-800">
        <div class="mx-auto flex max-w-7xl flex-col items-center justify-between gap-4 px-4 py-6 sm:flex-row sm:px-6 lg:px-8">
            <p class="text-xs text-slate-400">&copy; <?= $year ?> <?= $this->e($appName) ?>. All rights reserved.</p>
            <div class="flex items-center gap-2.5" aria-label="Accepted payment methods">
                <span class="text-[11px] font-medium text-slate-400">We accept</span>
                <span class="flex items-center gap-2 rounded-md border border-slate-200 bg-white px-2.5 py-1 dark:border-slate-700 dark:bg-slate-900">
                    <span class="text-xs font-extrabold italic leading-none text-[#1A1F71]">VISA</span>
                    <svg viewBox="0 0 36 24" class="h-4 w-auto" aria-label="Mastercard"><circle cx="15" cy="12" r="8" fill="#EB001B"/><circle cx="23" cy="12" r="8" fill="#F79E1B"/><path d="M19 6.5a8 8 0 000 11 8 8 0 000-11z" fill="#FF5F00"/></svg>
                    <span class="text-[10px] font-extrabold leading-none"><span class="text-[#097DC6]">Ru</span><span class="text-[#F58220]">Pay</span></span>
                    <svg viewBox="0 0 80 32" class="h-4 w-auto" aria-label="UPI"><path d="M4 4h10L9 28H-1z" fill="#FF7300"/><path d="M12 4h10L17 28H7z" fill="#0C8A3E"/><text x="28" y="23" font-family="Arial, sans-serif" font-weight="700" font-size="18" fill="#0F3CC9">UPI</text></svg>
                    <span class="text-xs font-extrabold italic leading-none"><span class="text-[#003087]">Pay</span><span class="text-[#009CDE]">Pal</span></span>
                </span>
            </div>
        </div>
    </div>
</footer>
<style>[x-cloak]{display:none!important}</style>
