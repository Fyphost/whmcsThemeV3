<?php
/**
 * Domain search + add box for the cart page.
 *
 * @var \DedicatedCart\Core\View $this
 * @var string $heading
 */
$heading = $heading ?? 'Add another domain';
?>
<div class="mt-6 rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900 sm:p-5" data-domain-finder>
    <div class="flex items-center gap-2">
        <svg class="h-5 w-5 flex-none text-brand-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a15 15 0 010 18M12 3a15 15 0 000 18"/></svg>
        <h2 class="text-base font-bold"><?= $this->e($heading) ?></h2>
    </div>
    <p class="mt-1 text-xs text-slate-400">We check availability before anything is added to your cart.</p>

    <div class="mt-3 flex gap-2">
        <div class="relative min-w-0 flex-1">
            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-slate-400">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
            </span>
            <input type="text" data-domain-finder-input placeholder="Find a domain, e.g. mybrand or mybrand.com"
                autocapitalize="off" spellcheck="false"
                class="w-full rounded-lg border border-slate-300 bg-white py-2.5 pl-9 pr-3 text-sm dark:border-slate-700 dark:bg-slate-800">
        </div>
        <button type="button" data-domain-finder-search class="flex-none rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">Search</button>
    </div>

    <div data-domain-finder-results class="mt-3 space-y-2 text-sm"></div>
</div>
