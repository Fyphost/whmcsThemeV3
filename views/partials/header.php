<?php
/** @var \DedicatedCart\Core\View $this */
use function DedicatedCart\Support\config;
use function DedicatedCart\Support\url;

/** @var \DedicatedCart\WHMCS\Auth $auth */
$auth = $auth ?? null;
$client = ($auth && $auth->check()) ? $auth->client() : null;
$appName = (string) config('app.name', 'Dedicated Servers');
?>
<header class="sticky top-0 z-40 border-b border-slate-200/70 bg-white/80 backdrop-blur dark:border-slate-800 dark:bg-slate-900/80">
    <div class="mx-auto flex h-16 max-w-7xl items-center justify-between px-4 sm:px-6 lg:px-8">
        <div class="flex items-center gap-8">
            <a href="<?= $this->e(url('/')) ?>" class="flex items-center" aria-label="<?= $this->e($appName) ?>">
                <img src="https://www.fyphost.com/wp-content/uploads/2025/05/cropped-20250506_170831_00006.png"
                     alt="<?= $this->e($appName) ?>" class="h-8 w-auto sm:h-9" loading="eager" decoding="async">
            </a>
            <nav class="hidden items-center gap-6 text-sm font-medium text-slate-600 dark:text-slate-300 md:flex">
                <a class="transition hover:text-brand-600" href="<?= $this->e(url('servers')) ?>">Dedicated Servers</a>
                <a class="transition hover:text-brand-600" href="<?= $this->e(url('compare')) ?>">Compare Plans</a>
            </nav>
        </div>

        <div class="flex items-center gap-2 sm:gap-3">
            <!-- Dark / light toggle -->
            <button type="button" @click="dark = !dark; localStorage.setItem('theme', dark ? 'dark' : 'light')"
                class="grid h-9 w-9 place-items-center rounded-lg text-slate-500 transition hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800"
                aria-label="Toggle theme">
                <svg x-show="!dark" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path d="M21 12.79A9 9 0 1111.21 3 7 7 0 0021 12.79z"/></svg>
                <svg x-show="dark" x-cloak class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41m11.32 11.32l1.41 1.41M2 12h2m16 0h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>
            </button>

            <!-- Cart -->
            <a href="<?= $this->e(url('cart')) ?>" class="relative grid h-9 w-9 place-items-center rounded-lg text-slate-600 transition hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800" aria-label="Cart">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                <span id="cart-count" data-cart-count
                    class="absolute -right-1 -top-1 grid h-5 min-w-[1.25rem] place-items-center rounded-full bg-brand-600 px-1 text-[11px] font-bold text-white">0</span>
            </a>

            <?php if ($client): ?>
                <div class="relative" x-data="{ open: false }">
                    <button @click="open = !open" class="flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-1.5 text-sm font-medium dark:border-slate-700">
                        <span class="grid h-6 w-6 place-items-center rounded-full bg-brand-100 text-xs font-bold text-brand-700"><?= $this->e(strtoupper(substr((string) ($client['firstname'] ?? 'U'), 0, 1))) ?></span>
                        <span class="hidden sm:inline"><?= $this->e($client['firstname'] ?? 'Account') ?></span>
                    </button>
                    <div x-show="open" x-cloak @click.outside="open = false" class="absolute right-0 mt-2 w-52 rounded-xl border border-slate-200 bg-white py-1 shadow-xl dark:border-slate-700 dark:bg-slate-900">
                        <div class="border-b border-slate-100 px-4 py-2 dark:border-slate-800">
                            <div class="truncate text-sm font-semibold"><?= $this->e(trim((string) (($client['firstname'] ?? '') . ' ' . ($client['lastname'] ?? ''))) ?: 'My account') ?></div>
                            <div class="truncate text-[11px] text-slate-400"><?= $this->e((string) ($client['email'] ?? '')) ?></div>
                        </div>
                        <a href="<?= $this->e(url('sso/whmcs') . '?goto=' . rawurlencode('clientarea.php?action=orders')) ?>" class="flex items-center gap-2 px-4 py-2 text-sm hover:bg-slate-50 dark:hover:bg-slate-800">
                            <svg class="h-4 w-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/></svg>
                            My Orders
                        </a>
                        <a href="<?= $this->e(url('sso/whmcs')) ?>" class="flex items-center gap-2 px-4 py-2 text-sm hover:bg-slate-50 dark:hover:bg-slate-800">
                            <svg class="h-4 w-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                            Client Area
                        </a>
                        <a href="<?= $this->e(url('cart')) ?>" class="flex items-center gap-2 px-4 py-2 text-sm hover:bg-slate-50 dark:hover:bg-slate-800">
                            <svg class="h-4 w-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                            My Cart
                        </a>
                        <a href="<?= $this->e(url('logout')) ?>" class="flex items-center gap-2 border-t border-slate-100 px-4 py-2 text-sm text-rose-600 hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-800">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                            Sign out
                        </a>
                    </div>
                </div>
            <?php else: ?>
                <a href="<?= $this->e(url('login')) ?>" class="hidden rounded-lg px-3 py-1.5 text-sm font-medium text-slate-600 hover:text-brand-600 dark:text-slate-300 sm:block">Sign in</a>
                <a href="<?= $this->e(url('register')) ?>" class="rounded-lg bg-brand-600 px-3.5 py-1.5 text-sm font-semibold text-white shadow-lg shadow-brand-600/30 transition hover:bg-brand-700">Get started</a>
            <?php endif; ?>
        </div>
    </div>
</header>
