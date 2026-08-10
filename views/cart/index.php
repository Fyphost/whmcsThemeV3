<?php
/**
 * @var \DedicatedCart\Core\View $this
 * @var array<string,mixed> $summary
 * @var string|null $promo
 * @var string $user_country
 * @var array<string,mixed>|null $domain_results
 * @var string $billing_contact
 * @var \DedicatedCart\Cart\DomainConfig|null $domain_settings
 */
use function DedicatedCart\Support\url;
use function DedicatedCart\Support\config;
$this->layout('layouts.app', ['title' => 'Your Cart']);
$items = $summary['items'] ?? [];
$f = $summary['formatted'] ?? [];
$cur = $summary['currency'] ?? ['prefix' => '', 'suffix' => ''];
$catalog = (string) config('catalog.url', '');
$userCountry = $user_country ?? 'IN';
$money = static fn (float $a): string => ($cur['prefix'] ?? '') . number_format($a, 2) . ($cur['suffix'] ?? '');
// Representative free-domain value shown in the upsell, by currency.
$ccode = strtoupper((string) ($cur['code'] ?? 'USD'));
$domainValueMap = ['USD' => '12.99', 'INR' => '1199', 'EUR' => '11.99', 'GBP' => '9.99', 'AUD' => '18.99', 'CAD' => '17.99', 'AED' => '47', 'SGD' => '17', 'NZD' => '19.99'];
$dvNum = $domainValueMap[$ccode] ?? '12.99';
$freeDomainValue = $money((float) $dvNum);
$zeroPrice = ($cur['prefix'] ?? '') . '0' . ($cur['suffix'] ?? '') . '/yr';
$zeroFmt = ($cur['prefix'] ?? '') . '0' . ($cur['suffix'] ?? '');
// Standalone domain-registration lines.
$domainCount = (int) ($summary['domain_count'] ?? 0);
$billingContact = (string) ($billing_contact ?? '');
$domainSettings = $domain_settings ?? null;
$domainResults = is_array($domain_results ?? null) ? $domain_results : null;
$rejectedDomains = $domainResults['rejected'] ?? [];
$skippedDomains = array_merge($domainResults['skipped'] ?? [], $domainResults['over_limit'] ?? []);
?>
<?php $this->section('content'); ?>
<div class="mx-auto max-w-3xl px-4 pb-36 pt-6 sm:px-6 sm:pt-8">
    <h1 class="text-2xl font-extrabold tracking-tight sm:text-3xl">Your cart</h1>

    <?php if ($rejectedDomains !== [] || $skippedDomains !== []): ?>
        <div class="mt-5 rounded-2xl border border-amber-200 bg-amber-50 p-4 dark:border-amber-800/30 dark:bg-amber-900/20">
            <p class="flex items-center gap-2 text-sm font-semibold text-amber-800 dark:text-amber-200">
                <svg class="h-5 w-5 flex-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M12 9v4m0 4h.01M10.3 3.86l-8 14A1 1 0 003.17 19h17.66a1 1 0 00.87-1.5l-8-14a1 1 0 00-1.74 0z"/></svg>
                Some domains could not be added
            </p>
            <ul class="mt-2 space-y-1 text-sm text-amber-800/90 dark:text-amber-200/90">
                <?php foreach ($rejectedDomains as $rejected): ?>
                    <li class="flex items-start gap-2">
                        <span class="mt-1.5 h-1 w-1 flex-none rounded-full bg-amber-500"></span>
                        <span><strong class="break-all"><?= $this->e((string) $rejected['domain']) ?></strong> — <?= $this->e((string) $rejected['message']) ?></span>
                    </li>
                <?php endforeach; ?>
                <?php foreach ($skippedDomains as $skipped): ?>
                    <li class="flex items-start gap-2">
                        <span class="mt-1.5 h-1 w-1 flex-none rounded-full bg-amber-500"></span>
                        <span><strong class="break-all"><?= $this->e((string) $skipped) ?></strong> — not checked. Please search for it again.</span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if (empty($items)): ?>
        <div class="mt-8 rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center dark:border-slate-700 dark:bg-slate-900">
            <p class="text-slate-500">Your cart is empty.</p>
            <a href="<?= $this->e($catalog ?: url('/')) ?>" class="mt-4 inline-block rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-brand-700">Browse plans</a>
        </div>
        <?= $this->partial('cart.partials.domain_search', ['heading' => 'Register a domain name']) ?>
    <?php else: ?>
    <div class="mt-6 space-y-5" data-country="<?= $this->e($userCountry) ?>">

        <?php foreach ($items as $item): ?>
            <?php if (!empty($item['is_domain'])): ?>
                <?= $this->partial('cart.partials.domain_line', ['item' => $item]) ?>
                <?php continue; ?>
            <?php endif; ?>
        <?php
            $lineId  = (string) $item['line_id'];
            $cycles  = $item['available_cycles'] ?? [];
            $type    = (string) ($item['product_type'] ?? 'other');
            $months  = (int) $item['billing_months'];
            $fd      = $item['free_domain'] ?? ['enabled' => false, 'terms' => [], 'tlds' => []];
            $freeOn  = !empty($fd['enabled']);
            $eligibleFree = !empty($item['free_domain_eligible']);
            // First available billing term that qualifies for the free domain
            // (used to upsell "switch to get it free").
            $freeTermKey = null; $freeTermLabel = '';
            foreach ($cycles as $cy) {
                if (in_array($cy['key'], (array) ($fd['terms'] ?? []), true)) { $freeTermKey = $cy['key']; $freeTermLabel = $cy['label']; break; }
            }
            // Longest available term = best value, recommended.
            $recKey = null; $recMonths = 0;
            foreach ($cycles as $cy) { if ((int) $cy['months'] > $recMonths) { $recMonths = (int) $cy['months']; $recKey = $cy['key']; } }
            $showRecommend = $recKey !== null && $recKey !== $item['billing_cycle'] && $recMonths > $months;
        ?>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900 sm:p-6"
             data-line="<?= $this->e($lineId) ?>" data-cycle="<?= $this->e($item['billing_cycle']) ?>" data-free-eligible="<?= $eligibleFree ? '1' : '0' ?>" data-months="<?= $months ?>" data-zero="<?= $this->e($zeroPrice) ?>" data-cur-prefix="<?= $this->e((string) ($cur['prefix'] ?? '')) ?>" data-cur-suffix="<?= $this->e((string) ($cur['suffix'] ?? '')) ?>" data-domain-default="<?= $this->e($dvNum) ?>">
            <div class="flex items-start justify-between gap-3">
                <div class="flex items-center gap-3">
                    <span class="grid h-10 w-10 flex-none place-items-center rounded-xl bg-brand-50 text-brand-600 dark:bg-slate-800">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><rect x="3" y="4" width="18" height="6" rx="1"/><rect x="3" y="14" width="18" height="6" rx="1"/><path d="M7 7h.01M7 17h.01"/></svg>
                    </span>
                    <div>
                        <h3 class="text-base font-bold leading-tight sm:text-lg"><?= $this->e($item['name']) ?></h3>
                        <p class="text-[11px] uppercase tracking-wide text-slate-400"><?= $this->e($type) ?> plan</p>
                    </div>
                </div>
                <button type="button" data-remove-item="<?= $this->e($lineId) ?>" class="rounded-lg p-1.5 text-slate-400 transition hover:bg-rose-50 hover:text-rose-600" aria-label="Remove">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>


            <div class="mt-4 grid gap-4 sm:grid-cols-2 sm:items-start">
                <!-- Custom billing-period picker -->
                <div x-data="{ open: false }" class="relative">
                    <label class="text-xs font-semibold text-slate-500">Billing period</label>
                    <button type="button" @click="open = !open"
                        class="mt-1.5 flex w-full items-center justify-between gap-2 rounded-xl border-2 border-slate-200 bg-white px-4 py-3 text-left text-sm font-semibold transition hover:border-brand-400 dark:border-slate-700 dark:bg-slate-800">
                        <span><?= $this->e($item['billing_cycle_label']) ?> · <?= $this->e($item['formatted_monthly']) ?>/mo</span>
                        <svg class="h-4 w-4 flex-none text-slate-400 transition" :class="open && 'rotate-180'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M6 9l6 6 6-6"/></svg>
                    </button>
                    <div x-show="open" x-cloak @click.outside="open = false" x-transition
                        class="absolute z-20 mt-2 w-full overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl dark:border-slate-700 dark:bg-slate-900">
                        <?php foreach ($cycles as $cy):
                            $isSel = $cy['key'] === $item['billing_cycle'];
                            $isRec = $cy['key'] === $recKey;
                        ?>
                        <button type="button" data-period-option="<?= $this->e($cy['key']) ?>"
                            class="flex w-full items-center justify-between gap-3 px-4 py-3 text-left text-sm transition hover:bg-brand-50 dark:hover:bg-slate-800 <?= $isSel ? 'bg-brand-50/70 dark:bg-slate-800' : '' ?>">
                            <span class="flex items-center gap-2 font-semibold">
                                <?= $this->e($cy['label']) ?>
                                <?php if ($isRec): ?><span class="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300">Best value</span><?php endif; ?>
                            </span>
                            <span class="font-bold text-brand-600"><?= $this->e($money((float) $cy['monthly_eq'])) ?>/mo</span>
                        </button>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Price -->
                <div class="sm:text-right">
                    <?php if ((int) ($item['savings_percent'] ?? 0) > 0): ?>
                        <span class="mb-1 inline-block rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-bold text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300">Save <?= (int) $item['savings_percent'] ?>%</span>
                    <?php endif; ?>
                    <div class="text-2xl font-extrabold text-brand-600 sm:text-3xl"><?= $this->e($item['formatted_monthly']) ?><span class="text-sm font-semibold text-slate-400">/mo</span></div>
                    <div class="text-xs text-slate-400 line-through"><?= $this->e($item['formatted_monthly_anchor']) ?>/mo</div>
                    <div class="mt-0.5 text-xs text-slate-400"><?= $this->e($item['formatted_first']) ?> billed for <?= $months ?> mo</div>
                </div>
            </div>

            <?php if ($showRecommend): ?>
                <button type="button" data-period-option="<?= $this->e($recKey) ?>"
                    class="mt-3 flex w-full items-center gap-2 rounded-xl bg-amber-50 px-3 py-2.5 text-left text-xs font-medium text-amber-800 transition hover:bg-amber-100 dark:bg-amber-900/20 dark:text-amber-200">
                    <svg class="h-4 w-4 flex-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                    Switch to <?= $recMonths ?> months to unlock the biggest discount.
                </button>
            <?php endif; ?>


            <?php if (in_array($type, ['hosting', 'other'], true)): ?>
            <?php if ($freeOn && !$eligibleFree && $freeTermKey !== null): ?>
            <!-- Plan offers a free domain, but the selected term doesn't qualify -> upsell. -->
            <div class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-4 dark:border-amber-800/30 dark:bg-amber-900/20">
                <div class="flex items-start gap-2 text-sm text-amber-800 dark:text-amber-200">
                    <svg class="mt-0.5 h-5 w-5 flex-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M12 9v4m0 4h.01M10.3 3.86l-8 14A1 1 0 003.17 19h17.66a1 1 0 00.87-1.5l-8-14a1 1 0 00-1.74 0z"/></svg>
                    <span><strong>Want a Free Domain?</strong> Switch to <strong><?= $this->e($freeTermLabel) ?></strong> to get a free domain for 1 year. <button type="button" data-period-option="<?= $this->e($freeTermKey) ?>" class="font-bold underline">Switch now</button></span>
                </div>
            </div>
            <?php else: ?>
            <!-- Domain box: free (term qualifies) OR paid search (plan has no free domain). -->
            <div class="mt-4 rounded-xl border border-slate-200 p-4 dark:border-slate-700" data-domain-box>
                <?php if (!empty($item['domain'])): ?>
                <div class="mb-3 flex items-center justify-between gap-2 rounded-lg border px-3 py-2.5 <?= $eligibleFree ? 'border-emerald-200 bg-emerald-50 dark:border-emerald-800/40 dark:bg-emerald-900/20' : 'border-slate-200 bg-slate-50 dark:border-slate-700 dark:bg-slate-800' ?>" data-domain-selected>
                    <span class="flex min-w-0 items-center gap-2 <?= $eligibleFree ? 'text-emerald-800 dark:text-emerald-200' : '' ?>">
                        <svg class="h-5 w-5 flex-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M9 12l2 2 4-4"/><circle cx="12" cy="12" r="9"/></svg>
                        <span class="min-w-0">
                            <span class="block truncate text-sm font-bold"><?= $this->e((string) $item['domain']) ?></span>
                            <span class="block text-[11px] opacity-80"><?= $eligibleFree ? 'Free domain for 1 year · included' : ('Domain · 1 year · ' . $this->e((string) ($item['formatted_domain'] ?? ''))) ?></span>
                        </span>
                    </span>
                    <button type="button" data-domain-remove class="flex-none rounded-lg border px-2.5 py-1 text-xs font-semibold transition <?= $eligibleFree ? 'border-emerald-300 text-emerald-700 hover:bg-emerald-100 dark:border-emerald-700 dark:text-emerald-200' : 'border-slate-300 text-slate-600 hover:bg-slate-100 dark:border-slate-600 dark:text-slate-300' ?>">Remove</button>
                </div>
                <?php endif; ?>

                <?php if ($eligibleFree): ?>
                <?php if (empty($item['domain'])): ?>
                <div class="mb-3 flex items-start gap-2 rounded-lg bg-emerald-50 p-2.5 text-sm text-emerald-800 dark:bg-emerald-900/20 dark:text-emerald-200">
                    <svg class="mt-0.5 h-5 w-5 flex-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M9 12l2 2 4-4"/><circle cx="12" cy="12" r="9"/></svg>
                    <span><strong>FREE domain for 1 year</strong> is included with this term — search and claim it now, or pick it later.</span>
                </div>
                <?php endif; ?>
                <div class="flex items-center gap-2 font-semibold">
                    <svg class="h-5 w-5 text-brand-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a15 15 0 010 18M12 3a15 15 0 000 18"/></svg>
                    <?= !empty($item['domain']) ? 'Want a different name? Search below' : 'Free domain for 1 year' ?>
                </div>
                <?php else: ?>
                <div class="flex items-center gap-2 font-semibold">
                    <svg class="h-5 w-5 text-brand-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a15 15 0 010 18M12 3a15 15 0 000 18"/></svg>
                    Search your perfect domain
                </div>
                <div class="mt-1 text-xs text-slate-400">Add a domain to your order (registered for 1 year).</div>
                <?php endif; ?>

                <div class="mt-3 flex gap-2">
                    <div class="relative min-w-0 flex-1">
                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-slate-400">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
                        </span>
                        <input type="text" data-domain-input value="<?= $this->e((string) ($item['domain'] ?? '')) ?>" placeholder="Search a name, e.g. recognirx"
                            class="w-full rounded-lg border border-slate-300 bg-white py-2.5 pl-9 pr-3 text-sm dark:border-slate-700 dark:bg-slate-800">
                    </div>
                    <button type="button" data-domain-search class="rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">Search</button>
                </div>
                <div data-domain-result class="mt-3 space-y-2 text-sm"></div>
                <button type="button" data-domain-later class="mt-2 text-xs font-medium text-slate-400 underline hover:text-brand-600"><?= $eligibleFree ? "I'll choose my free domain later" : 'Continue without a domain' ?></button>
            </div>
            <?php endif; ?>
            <?php endif; ?>

            <?php if (!empty($item['config_groups'])): ?>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <?php foreach ($item['config_groups'] as $group): ?>
                    <?php foreach ($group['options'] as $opt):
                        $sel = $item['config_selected'][$opt['id']]['optionid'] ?? null;
                        $selQty = $item['config_selected'][$opt['id']]['qty'] ?? 1;
                        $isQty = (int) $opt['type'] === 4;
                    ?>
                    <div>
                        <label class="text-xs font-semibold text-slate-500"><?= $this->e($opt['name']) ?></label>
                        <?php if ($isQty): $choice = $opt['choices'][0] ?? null; ?>
                            <?php if ($choice): ?>
                            <input type="number" min="<?= (int) ($opt['qtyminimum'] ?: 0) ?>" max="<?= (int) ($opt['qtymaximum'] ?: 999) ?>"
                                value="<?= (int) $selQty ?>" data-config="<?= (int) $opt['id'] ?>" data-optionid="<?= (int) $choice['id'] ?>"
                                class="mt-1.5 w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                            <?php endif; ?>
                        <?php else: ?>
                            <select data-config="<?= (int) $opt['id'] ?>" class="mt-1.5 w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                                <?php if (empty($opt['required'])): ?><option value="0">None</option><?php endif; ?>
                                <?php foreach ($opt['choices'] as $choice):
                                    $cyc = $choice['pricing']['cycles'][$item['billing_cycle']] ?? null;
                                    $add = $cyc && (float) $cyc['amount'] > 0 ? ' (+' . $this->e($money((float) $cyc['amount'])) . ')' : '';
                                ?>
                                    <option value="<?= (int) $choice['id'] ?>" <?= (int) $sel === (int) $choice['id'] ? 'selected' : '' ?>><?= $this->e($choice['name']) . $add ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                <?php endforeach; ?>
                <div class="sm:col-span-2">
                    <button type="button" data-apply="<?= $this->e($lineId) ?>" class="rounded-lg border border-slate-300 px-4 py-1.5 text-xs font-semibold transition hover:border-brand-500 hover:text-brand-600 dark:border-slate-700">Update configuration</button>
                </div>
            </div>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>

    <?php if ($domainCount > 0 && $domainSettings !== null): ?>
        <?= $this->partial('cart.partials.domain_settings', [
            'settings'        => $domainSettings,
            'billing_contact' => $billingContact,
            'domain_count'    => $domainCount,
        ]) ?>
    <?php endif; ?>

    <?= $this->partial('cart.partials.domain_search', [
        'heading' => $domainCount > 0 ? 'Add another domain' : 'Add a domain name',
    ]) ?>

    <!-- Promo + totals -->
    <div class="mt-6 rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900 sm:p-5">
        <form data-promo-form class="flex gap-2">
            <input type="text" name="promo_code" value="<?= $this->e((string) ($promo ?? '')) ?>" placeholder="Have a coupon code?"
                class="min-w-0 flex-1 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800">
            <button type="submit" class="rounded-lg border border-slate-300 px-4 text-sm font-semibold dark:border-slate-700">Apply</button>
        </form>
        <dl class="mt-5 space-y-2 text-sm">
            <div class="flex justify-between"><dt class="text-slate-500">Subtotal</dt><dd><?= $this->e($f['plans_total'] ?? $f['items_total'] ?? '') ?></dd></div>
            <?php foreach ($items as $it): if (!empty($it['domain'])): ?>
                <div class="flex items-start justify-between gap-2">
                    <dt class="min-w-0">
                        <span class="flex items-center gap-1.5 font-medium <?= !empty($it['domain_is_free']) ? 'text-emerald-600' : 'text-slate-600 dark:text-slate-300' ?>">
                            <svg class="h-4 w-4 flex-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a15 15 0 010 18M12 3a15 15 0 000 18"/></svg>
                            <?php if (!empty($it['domain_is_free'])): ?>
                                Free domain for 1 year
                            <?php else: ?>
                                Domain · <?= $this->e(strtolower((string) ($it['billing_cycle_label'] ?? '1 year'))) ?>
                            <?php endif; ?>
                        </span>
                        <span class="mt-0.5 block break-all text-xs text-slate-400"><?= $this->e((string) $it['domain']) ?></span>
                    </dt>
                    <dd class="flex-none whitespace-nowrap text-right">
                        <?php if (!empty($it['domain_is_free'])): ?>
                            <span class="text-xs text-slate-400 line-through"><?= $this->e($freeDomainValue) ?></span>
                            <span class="ml-1 font-semibold text-emerald-600"><?= $this->e($zeroFmt) ?></span>
                        <?php else: ?>
                            <span class="font-semibold"><?= $this->e((string) ($it['formatted_domain'] ?? '')) ?></span>
                            <?php if (!empty($it['id_protection']['requested']) && !empty($it['id_protection']['free'])): ?>
                                <span class="mt-0.5 block text-[11px] font-semibold text-emerald-600">incl. free privacy</span>
                            <?php endif; ?>
                        <?php endif; ?>
                    </dd>
                </div>
            <?php endif; endforeach; ?>
            <?php if (($summary['discount_amount'] ?? 0) > 0): ?>
                <div class="flex justify-between text-emerald-600"><dt>Discount<?= !empty($summary['promo']['code']) ? ' (' . $this->e($summary['promo']['code']) . ')' : '' ?></dt><dd>-<?= $this->e($f['discount'] ?? '') ?></dd></div>
            <?php endif; ?>
            <?php if (($summary['tax_total'] ?? 0) > 0): ?>
                <div class="flex justify-between"><dt class="text-slate-500"><?= $this->e($summary['tax_name'] ?: 'Tax') ?></dt><dd><?= $this->e($f['tax'] ?? '') ?></dd></div>
            <?php endif; ?>
            <div class="flex justify-between border-t border-slate-200 pt-2 text-base font-extrabold dark:border-slate-700"><dt>Total due today</dt><dd class="text-brand-600"><?= $this->e($f['total'] ?? '') ?></dd></div>
            <?php if (($summary['savings_total'] ?? 0) > 0): ?>
                <div class="mt-1 flex justify-between font-bold text-emerald-600"><dt>You save</dt><dd><?= $this->e($f['savings'] ?? '') ?></dd></div>
            <?php endif; ?>
        </dl>
    </div>
    <?php endif; ?>
</div>

<?php if (!empty($items)): ?>
<div class="fixed inset-x-0 bottom-0 z-30 border-t border-slate-200 bg-white/95 backdrop-blur dark:border-slate-800 dark:bg-slate-900/95">
    <div class="mx-auto flex max-w-3xl items-center justify-between gap-3 px-4 py-3 sm:px-6">
        <div class="min-w-0">
            <div class="truncate text-base font-extrabold sm:text-lg">Total: <?= $this->e($f['total'] ?? '') ?></div>
            <?php if (($summary['savings_total'] ?? 0) > 0): ?>
                <div class="truncate text-xs font-semibold text-emerald-600">You save <?= $this->e($f['savings'] ?? '') ?></div>
            <?php else: ?>
                <div class="truncate text-xs text-slate-400">Taxes included where applicable</div>
            <?php endif; ?>
        </div>
        <a href="<?= $this->e(url('checkout/information')) ?>" class="flex-none rounded-xl bg-brand-600 px-6 py-3 text-sm font-semibold text-white shadow-lg shadow-brand-600/30 transition hover:bg-brand-700 sm:px-10">Continue</a>
    </div>
</div>
<?php endif; ?>
<?php $this->endSection(); ?>


<?php $this->section('scripts'); ?>
<script>
(function () {
    var BASE = (window.CART_BASE || '/').replace(/\/+$/, '/');
    function u(p){ return BASE.replace(/\/$/, '') + '/' + String(p).replace(/^\//, ''); }
    function post(path, data){
        return fetch(u(path), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': window.CSRF_TOKEN, 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            body: JSON.stringify(data || {})
        }).then(function (r) { return r.json().then(function (b) { return { ok: r.ok, body: b }; }); });
    }
    function toast(m, t){ if (window.cartToast) { window.cartToast(m, t || 'info'); } }
    var country = (document.querySelector('[data-country]') || {}).dataset ? document.querySelector('[data-country]').dataset.country : 'IN';

    function collect(card, cycleOverride){
        var payload = { line_id: card.getAttribute('data-line'), config: {} };
        payload.billing_cycle = cycleOverride || card.getAttribute('data-cycle') || '';
        var domain = card.querySelector('[data-domain-input]');
        if (domain) {
            payload.domain = domain.value.trim();
            payload.domain_price = parseFloat(domain.getAttribute('data-domain-price') || '0') || 0;
        }
        card.querySelectorAll('[data-config]').forEach(function (el) {
            var cid = el.getAttribute('data-config');
            if (el.tagName === 'SELECT') {
                if (el.value && el.value !== '0') { payload.config[cid] = { optionid: el.value, qty: 1 }; }
            } else {
                payload.config[cid] = { optionid: el.getAttribute('data-optionid'), qty: parseInt(el.value || '1', 10) };
            }
        });
        return payload;
    }
    function apply(card, cycleOverride){
        post('cart/update', collect(card, cycleOverride)).then(function (res) {
            if (res.ok && res.body.success) { window.location.reload(); }
            else { toast((res.body && res.body.message) || 'Could not update cart', 'error'); }
        }).catch(function () { toast('Network error', 'error'); });
    }
    function esc(s){ return String(s).replace(/[&<>"]/g, function (c){ return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'})[c]; }); }

    document.querySelectorAll('[data-line]').forEach(function (card) {
        // Custom period picker + recommendation + "switch to yearly".
        card.querySelectorAll('[data-period-option]').forEach(function (btn) {
            btn.addEventListener('click', function () { apply(card, btn.getAttribute('data-period-option')); });
        });
        var applyBtn = card.querySelector('[data-apply]');
        if (applyBtn) { applyBtn.addEventListener('click', function () { apply(card); }); }

        // Domain search -> ranked TLD suggestions.
        var searchBtn = card.querySelector('[data-domain-search]');
        var input = card.querySelector('[data-domain-input]');
        var result = card.querySelector('[data-domain-result]');
        var freeEligible = card.getAttribute('data-free-eligible') === '1';
        var zero = card.getAttribute('data-zero') || '0';
        var curPrefix = card.getAttribute('data-cur-prefix') || '';
        var curSuffix = card.getAttribute('data-cur-suffix') || '';
        var domainDefault = parseFloat(card.getAttribute('data-domain-default') || '0') || 0;
        function money(n){ return curPrefix + (Number(n) || 0).toFixed(2) + curSuffix; }
        function selectDomain(name, price){
            if (!input) { return; }
            input.value = name;
            input.setAttribute('data-domain-price', String(price || 0));
            apply(card);
        }
        if (searchBtn && input && result) {
            var run = function () {
                var term = input.value.trim();
                if (!term) { result.innerHTML = '<span class="text-rose-600">Enter a name to search.</span>'; return; }
                result.innerHTML = '<div class="flex items-center gap-2 text-slate-500"><svg class="h-4 w-4 animate-spin text-brand-600" viewBox="0 0 24 24" fill="none"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path></svg><span>Searching domains…</span></div>';
                post('api/domain/search', { term: term, country: country }).then(function (res) {
                    if (!res.ok || !res.body.success) { result.innerHTML = '<span class="text-rose-600">' + esc((res.body && res.body.message) || 'Search failed') + '</span>'; return; }
                    var rows = (res.body.results || []).filter(function (r) {
                        // Exclude .shop domains from suggestions.
                        return !/\.shop$/i.test(String(r.domain || ''));
                    }).map(function (r) {
                        var price = 0, priceHtml;
                        if (!r.available) {
                            priceHtml = '<span class="text-slate-400">Taken</span>';
                        } else if (freeEligible) {
                            // Free domain for 1 year with this plan/term.
                            price = 0;
                            priceHtml = '<span class="font-bold text-emerald-600">' + esc(zero) + '</span>';
                        } else {
                            // Paid registration: use the looked-up price, else the store default.
                            price = (r.price != null && !isNaN(r.price) && Number(r.price) > 0) ? Number(r.price) : domainDefault;
                            priceHtml = '<span class="font-bold">' + esc(money(price) + '/yr') + '</span>';
                        }
                        var action = r.available
                            ? '<button type="button" data-domain-use="' + esc(r.domain) + '" data-domain-price="' + price + '" class="ml-3 flex-none rounded-lg bg-brand-600 px-3 py-1 text-xs font-semibold text-white">Add</button>'
                            : '';
                        return '<div class="flex items-center justify-between gap-2 rounded-lg border border-slate-200 px-3 py-2 dark:border-slate-700">' +
                            '<span class="min-w-0 flex-1 break-all font-medium">' + esc(r.domain) + '</span>' +
                            '<span class="flex flex-none items-center whitespace-nowrap">' + priceHtml + action + '</span></div>';
                    }).join('');
                    result.innerHTML = rows || '<span class="text-slate-400">No suggestions.</span>';
                    result.querySelectorAll('[data-domain-use]').forEach(function (b) {
                        b.addEventListener('click', function () { selectDomain(b.getAttribute('data-domain-use'), b.getAttribute('data-domain-price')); });
                    });
                }).catch(function () { result.innerHTML = '<span class="text-rose-600">Network error</span>'; });
            };
            searchBtn.addEventListener('click', run);
            input.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); run(); } });
        }
        var laterBtn = card.querySelector('[data-domain-later]');
        if (laterBtn && input) { laterBtn.addEventListener('click', function () { selectDomain('', 0); }); }
        var removeDomainBtn = card.querySelector('[data-domain-remove]');
        if (removeDomainBtn && input) { removeDomainBtn.addEventListener('click', function () { selectDomain('', 0); }); }
    });

    // ---------------------------------------------------------------------
    // Standalone domain lines: term + privacy (both change the price)
    // ---------------------------------------------------------------------
    document.querySelectorAll('[data-domain-line]').forEach(function (card) {
        function save() {
            var period = card.querySelector('[data-domain-period]');
            var privacy = card.querySelector('[data-domain-privacy]');
            post('cart/domain/update', {
                line_id: card.getAttribute('data-domain-line'),
                period: period ? parseInt(period.value || '1', 10) : 1,
                privacy: privacy ? !!privacy.checked : false
            }).then(function (res) {
                if (res.ok && res.body.success) { window.location.reload(); }
                else { toast((res.body && res.body.message) || 'Could not update the domain', 'error'); }
            }).catch(function () { toast('Network error', 'error'); });
        }

        var period = card.querySelector('[data-domain-period]');
        if (period) { period.addEventListener('change', save); }
        var privacy = card.querySelector('[data-domain-privacy]');
        if (privacy) { privacy.addEventListener('change', save); }
    });

    // ---------------------------------------------------------------------
    // Order-level domain settings: nameservers + registrant
    // ---------------------------------------------------------------------
    (function () {
        var panel = document.querySelector('[data-domain-settings]');
        if (!panel) { return; }
        var saveBtn = panel.querySelector('[data-domain-settings-save]');
        if (!saveBtn) { return; }

        saveBtn.addEventListener('click', function () {
            var payload = { nameservers: [], contact: {} };

            var mode = panel.querySelector('[data-domain-ns-mode]:checked');
            payload.nameserver_mode = mode ? mode.value : 'default';

            panel.querySelectorAll('[data-domain-ns]').forEach(function (el) {
                var value = el.value.trim();
                if (value) { payload.nameservers.push(value); }
            });

            var useBilling = panel.querySelector('[data-domain-use-billing]');
            payload.use_billing_contact = useBilling ? !!useBilling.checked : true;

            panel.querySelectorAll('[data-domain-contact]').forEach(function (el) {
                payload.contact[el.getAttribute('data-domain-contact')] = el.value.trim();
            });

            var original = saveBtn.innerHTML;
            saveBtn.disabled = true;
            saveBtn.innerHTML = '<span class="spinner"></span>';

            post('cart/domain/settings', payload).then(function (res) {
                if (res.ok && res.body.success) { window.location.reload(); return; }
                toast((res.body && res.body.message) || 'Could not save domain settings', 'error');
                saveBtn.disabled = false;
                saveBtn.innerHTML = original;
            }).catch(function () {
                toast('Network error', 'error');
                saveBtn.disabled = false;
                saveBtn.innerHTML = original;
            });
        });
    })();

    // ---------------------------------------------------------------------
    // Domain finder: search and add a standalone registration
    // ---------------------------------------------------------------------
    (function () {
        var box = document.querySelector('[data-domain-finder]');
        if (!box) { return; }

        var input = box.querySelector('[data-domain-finder-input]');
        var button = box.querySelector('[data-domain-finder-search]');
        var results = box.querySelector('[data-domain-finder-results]');

        function addDomain(name, btn) {
            var original = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner"></span>';
            post('cart/domain/add', { domain: name }).then(function (res) {
                if (res.ok && res.body.success) { window.location.reload(); return; }
                toast((res.body && res.body.message) || 'Could not add that domain', 'error');
                btn.disabled = false;
                btn.innerHTML = original;
            }).catch(function () {
                toast('Network error', 'error');
                btn.disabled = false;
                btn.innerHTML = original;
            });
        }

        function row(r) {
            var right;
            if (r.in_cart) {
                right = '<span class="text-xs font-semibold text-slate-400">In cart</span>';
            } else if (!r.available) {
                right = '<span class="text-xs text-slate-400">Taken</span>';
            } else if (!r.offered) {
                right = '<span class="text-xs text-slate-400">Not offered</span>';
            } else if (r.premium) {
                right = '<span class="text-xs text-amber-600">Premium — contact us</span>';
            } else {
                right = '<span class="mr-3 whitespace-nowrap font-bold text-emerald-600">' + esc(r.formatted_price) +
                    '<span class="ml-1 text-[11px] font-medium text-slate-400">/' + esc(r.period_label || '1 Year') + '</span></span>' +
                    '<button type="button" data-add-domain="' + esc(r.domain) + '" class="flex-none rounded-lg bg-brand-600 px-3 py-1 text-xs font-semibold text-white hover:bg-brand-700">Add</button>';
            }

            return '<div class="flex items-center justify-between gap-2 rounded-lg border border-slate-200 px-3 py-2 dark:border-slate-700">' +
                '<span class="min-w-0 flex-1 break-all font-medium">' + esc(r.domain) + '</span>' +
                '<span class="flex flex-none items-center">' + right + '</span></div>';
        }

        function run() {
            var term = input.value.trim();
            if (!term) { results.innerHTML = '<span class="text-rose-600">Enter a name to search.</span>'; return; }
            results.innerHTML = '<div class="flex items-center gap-2 text-slate-500"><svg class="h-4 w-4 animate-spin text-brand-600" viewBox="0 0 24 24" fill="none"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path></svg><span>Checking availability…</span></div>';

            post('api/domain/search', { term: term, country: country }).then(function (res) {
                if (!res.ok || !res.body.success) {
                    results.innerHTML = '<span class="text-rose-600">' + esc((res.body && res.body.message) || 'Search failed') + '</span>';
                    return;
                }
                var list = (res.body.results || []).filter(function (r) { return !/\.shop$/i.test(String(r.domain || '')); });
                results.innerHTML = list.length ? list.map(row).join('') : '<span class="text-slate-400">No suggestions.</span>';
                results.querySelectorAll('[data-add-domain]').forEach(function (btn) {
                    btn.addEventListener('click', function () { addDomain(btn.getAttribute('data-add-domain'), btn); });
                });
            }).catch(function () {
                results.innerHTML = '<span class="text-rose-600">Network error</span>';
            });
        }

        button.addEventListener('click', run);
        input.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); run(); } });
    })();
})();
</script>
<?php $this->endSection(); ?>
