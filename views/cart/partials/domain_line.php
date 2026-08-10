<?php
/**
 * A single domain-registration line in the cart.
 *
 * Only the settings WHMCS stores PER DOMAIN live here (registration term and
 * WHOIS privacy). Nameservers and the registrant address are stored on the order
 * in WHMCS, so they are edited once for the whole cart in
 * cart/partials/domain_settings.php.
 *
 * @var \DedicatedCart\Core\View $this
 * @var array<string,mixed> $item Priced domain line from PriceCalculator
 */
$lineId   = (string) $item['line_id'];
$domain   = (string) $item['domain'];
$terms    = $item['registration_terms'] ?? [];
$years    = (int) $item['registration_period'];
$idp      = $item['id_protection'] ?? ['available' => false, 'requested' => false, 'free' => true, 'formatted' => 'FREE'];
$nsMode   = (string) ($item['nameserver_mode'] ?? 'default');
$useBill  = !empty($item['use_billing_contact']);
$savings  = (int) ($item['savings_percent'] ?? 0);
?>
<div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900 sm:p-6"
     data-domain-line="<?= $this->e($lineId) ?>">

    <!-- Header -->
    <div class="flex items-start justify-between gap-3">
        <div class="flex min-w-0 items-center gap-3">
            <span class="grid h-10 w-10 flex-none place-items-center rounded-xl bg-brand-50 text-brand-600 dark:bg-slate-800">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a15 15 0 010 18M12 3a15 15 0 000 18"/></svg>
            </span>
            <div class="min-w-0">
                <h3 class="truncate text-base font-bold leading-tight sm:text-lg"><?= $this->e($domain) ?></h3>
                <p class="flex items-center gap-1 text-[11px] font-medium uppercase tracking-wide text-emerald-600">
                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path d="M5 13l4 4L19 7"/></svg>
                    Available · domain registration
                </p>
            </div>
        </div>
        <button type="button" data-remove-item="<?= $this->e($lineId) ?>" class="rounded-lg p-1.5 text-slate-400 transition hover:bg-rose-50 hover:text-rose-600" aria-label="Remove <?= $this->e($domain) ?>">
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M6 18L18 6M6 6l12 12"/></svg>
        </button>
    </div>

    <!-- Registration period + price -->
    <div class="mt-4 grid gap-4 sm:grid-cols-2 sm:items-start">
        <div>
            <label class="text-xs font-semibold text-slate-500" for="period-<?= $this->e($lineId) ?>">Registration period</label>
            <select id="period-<?= $this->e($lineId) ?>" data-domain-period
                class="mt-1.5 w-full rounded-xl border-2 border-slate-200 bg-white px-4 py-3 text-sm font-semibold dark:border-slate-700 dark:bg-slate-800">
                <?php foreach ($terms as $term): ?>
                    <option value="<?= (int) $term['years'] ?>" <?= (int) $term['years'] === $years ? 'selected' : '' ?>>
                        <?= $this->e($term['label']) ?> — <?= $this->e($term['formatted']) ?><?= (int) $term['savings_percent'] > 0 ? ' (save ' . (int) $term['savings_percent'] . '%)' : '' ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="sm:text-right">
            <?php if ($savings > 0): ?>
                <span class="mb-1 inline-block rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-bold text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300">Save <?= $savings ?>%</span>
            <?php endif; ?>
            <div class="text-2xl font-extrabold text-brand-600 sm:text-3xl"><?= $this->e($item['formatted_first']) ?></div>
            <div class="mt-0.5 text-xs text-slate-400"><?= $this->e($item['formatted_per_year'] ?? '') ?>/yr · <?= $this->e($item['billing_cycle_label']) ?></div>
        </div>
    </div>

    <!-- Free WHOIS privacy -->
    <?php if (!empty($idp['available'])): ?>
    <label class="mt-4 flex cursor-pointer items-start gap-3 rounded-xl border border-emerald-200 bg-emerald-50 p-3.5 dark:border-emerald-800/30 dark:bg-emerald-900/20">
        <input type="checkbox" data-domain-privacy <?= !empty($idp['requested']) ? 'checked' : '' ?>
            class="mt-0.5 h-4 w-4 flex-none rounded border-slate-300 text-brand-600">
        <span class="min-w-0 text-sm">
            <span class="flex flex-wrap items-center gap-2 font-semibold text-emerald-800 dark:text-emerald-200">
                Domain privacy protection
                <?php if (!empty($idp['free'])): ?>
                    <span class="rounded-full bg-emerald-600 px-2 py-0.5 text-[10px] font-bold uppercase text-white">Free</span>
                <?php else: ?>
                    <span class="rounded-full bg-slate-200 px-2 py-0.5 text-[10px] font-bold text-slate-700 dark:bg-slate-700 dark:text-slate-200">+<?= $this->e($idp['formatted']) ?></span>
                <?php endif; ?>
            </span>
            <span class="mt-0.5 block text-emerald-700/80 dark:text-emerald-300/80">Hides your name, address, email and phone number from the public WHOIS database.</span>
        </span>
    </label>
    <?php else: ?>
    <p class="mt-4 rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs text-slate-500 dark:border-slate-700 dark:bg-slate-800/50">
        Domain privacy is not available for .<?= $this->e((string) ($item['tld'] ?? '')) ?> — this registry publishes registrant details.
    </p>
    <?php endif; ?>

    <?php if ($nsMode === 'custom' || !$useBill): ?>
    <p class="mt-3 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-slate-400">
        <?php if ($nsMode === 'custom'): ?>
            <span class="inline-flex items-center gap-1">
                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M5 12h14M12 5l7 7-7 7"/></svg>
                Custom nameservers
            </span>
        <?php endif; ?>
        <?php if (!$useBill): ?>
            <span class="inline-flex items-center gap-1">
                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="3.5"/><path d="M5 20a7 7 0 0114 0"/></svg>
                Custom registrant
            </span>
        <?php endif; ?>
    </p>
    <?php endif; ?>
</div>
