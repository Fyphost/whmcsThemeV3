<?php
/**
 * @var \DedicatedCart\Core\View $this
 * @var array<string,mixed> $summary
 * @var string|null $promo
 */
use function DedicatedCart\Support\url;
use function DedicatedCart\Support\config;
$this->layout('layouts.app', ['title' => 'Your Cart']);
$items = $summary['items'] ?? [];
$f = $summary['formatted'] ?? [];
$cur = $summary['currency'] ?? ['prefix' => '', 'suffix' => ''];
$catalog = (string) config('catalog.url', '');
$money = static function (float $a) use ($cur): string {
    return ($cur['prefix'] ?? '') . number_format($a, 2) . ($cur['suffix'] ?? '');
};
?>
<?php $this->section('content'); ?>
<div class="mx-auto max-w-3xl px-4 pb-32 pt-8 sm:px-6">
    <h1 class="text-2xl font-extrabold tracking-tight sm:text-3xl">Your cart</h1>

    <?php if (empty($items)): ?>
        <div class="mt-8 rounded-2xl border border-dashed border-slate-300 bg-white p-12 text-center dark:border-slate-700 dark:bg-slate-900">
            <p class="text-slate-500">Your cart is empty.</p>
            <a href="<?= $this->e($catalog ?: url('/')) ?>" class="mt-4 inline-block rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-brand-700">Browse plans</a>
        </div>
    <?php else: ?>
    <div class="mt-6 space-y-5">

        <?php foreach ($items as $item):
            $lineId = (string) $item['line_id'];
            $cycles = $item['available_cycles'] ?? [];
            $type = (string) ($item['product_type'] ?? 'other');
            $fd = $item['free_domain'] ?? ['enabled' => false, 'terms' => [], 'tlds' => []];
            $fdEligible = !empty($item['free_domain_eligible']);
            $fdOffered = !empty($fd['enabled']);
            $fdValue = (string) ($item['free_domain_value_formatted'] ?? '');
        ?>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900" data-line="<?= $this->e($lineId) ?>">
            <div class="flex items-start justify-between gap-4">
                <div class="flex items-center gap-3">
                    <span class="grid h-10 w-10 flex-none place-items-center rounded-xl bg-brand-50 text-brand-600 dark:bg-slate-800">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><rect x="3" y="4" width="18" height="6" rx="1"/><rect x="3" y="14" width="18" height="6" rx="1"/><path d="M7 7h.01M7 17h.01"/></svg>
                    </span>
                    <div>
                        <h3 class="text-base font-bold leading-tight"><?= $this->e($item['name']) ?></h3>
                        <p class="text-xs uppercase tracking-wide text-slate-400"><?= $this->e($type) ?></p>
                    </div>
                </div>
                <button type="button" data-remove-item="<?= $this->e($lineId) ?>" class="rounded-lg p-1.5 text-slate-400 transition hover:bg-rose-50 hover:text-rose-600" aria-label="Remove">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <!-- Billing period -->
            <div class="mt-4">
                <label class="text-xs font-semibold text-slate-500">Billing period</label>
                <div class="mt-1.5 flex items-center justify-between gap-4">
                    <select data-period class="w-56 rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm font-medium dark:border-slate-700 dark:bg-slate-800">
                        <?php foreach ($cycles as $cy): ?>
                            <option value="<?= $this->e($cy['key']) ?>" <?= $cy['key'] === $item['billing_cycle'] ? 'selected' : '' ?>>
                                <?= $this->e($cy['label']) ?> &mdash; <?= $this->e($money((float) $cy['monthly_eq'])) ?>/mo
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="text-right">
                        <div class="text-2xl font-extrabold text-brand-600"><?= $this->e($item['formatted_monthly']) ?><span class="text-sm font-semibold text-slate-400">/mo</span></div>
                        <div class="text-xs text-slate-400"><?= $this->e($item['formatted_first']) ?> for <?= (int) $item['billing_months'] ?> mo</div>
                    </div>
                </div>
            </div>


            <?php if ($fdEligible): ?>
                <div class="mt-4 flex items-start gap-2 rounded-xl bg-emerald-50 p-3 text-sm text-emerald-800 dark:bg-emerald-900/20 dark:text-emerald-200">
                    <svg class="mt-0.5 h-5 w-5 flex-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M9 12l2 2 4-4"/><circle cx="12" cy="12" r="9"/></svg>
                    <span>Great news! This plan includes a <strong>FREE domain for 1 year</strong><?= !empty($fd['tlds']) ? ' (' . $this->e(implode(', ', array_map(fn($t) => '.' . $t, $fd['tlds']))) . ')' : '' ?> on this term.</span>
                </div>
            <?php elseif ($fdOffered): ?>
                <div class="mt-4 flex items-start gap-2 rounded-xl bg-amber-50 p-3 text-sm text-amber-800 dark:bg-amber-900/20 dark:text-amber-200">
                    <svg class="mt-0.5 h-5 w-5 flex-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M12 8v4m0 4h.01"/><circle cx="12" cy="12" r="9"/></svg>
                    <span><strong>Want a Free Domain?</strong> Pick a 12-month+ plan<?= $fdValue !== '' ? '. Save ' . $this->e($fdValue) : '' ?>.</span>
                </div>
            <?php endif; ?>

            <?php if (in_array($type, ['hosting', 'other'], true)): ?>
            <!-- Domain selection -->
            <div class="mt-4 rounded-xl border border-slate-200 p-4 dark:border-slate-700" data-domain-box
                data-free-domain="<?= $fdEligible ? '1' : '0' ?>"
                data-cur-prefix="<?= $this->e((string) ($cur['prefix'] ?? '')) ?>"
                data-cur-suffix="<?= $this->e((string) ($cur['suffix'] ?? '')) ?>">
                <div class="flex items-center gap-2 font-semibold">
                    <svg class="h-5 w-5 text-brand-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a15 15 0 010 18M12 3a15 15 0 000 18"/></svg>
                    Choose your domain
                </div>
                <div class="mt-3 flex gap-2">
                    <input type="text" data-domain-input value="<?= $this->e((string) ($item['domain'] ?? '')) ?>" placeholder="yourdomain.com"
                        class="min-w-0 flex-1 rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                    <button type="button" data-domain-search class="rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">Search</button>
                </div>
                <div data-domain-result class="mt-2 text-sm"></div>
                <button type="button" data-domain-later class="mt-2 text-xs font-medium text-slate-400 hover:text-brand-600">I'll choose my domain later</button>
            </div>
            <?php endif; ?>


            <?php if (!empty($item['config_groups'])): ?>
            <div class="mt-4 space-y-4">
                <?php foreach ($item['config_groups'] as $group): ?>
                    <?php foreach ($group['options'] as $opt):
                        $sel = $item['config_selected'][$opt['id']]['optionid'] ?? null;
                        $selQty = $item['config_selected'][$opt['id']]['qty'] ?? 1;
                        $isQty = (int) $opt['type'] === 4;
                    ?>
                    <div>
                        <label class="text-xs font-semibold text-slate-500"><?= $this->e($opt['name']) ?></label>
                        <?php if ($isQty): ?>
                            <?php $choice = $opt['choices'][0] ?? null; ?>
                            <?php if ($choice): ?>
                            <input type="number" min="<?= (int) ($opt['qtyminimum'] ?: 0) ?>" max="<?= (int) ($opt['qtymaximum'] ?: 999) ?>"
                                value="<?= (int) $selQty ?>" data-config="<?= (int) $opt['id'] ?>" data-optionid="<?= (int) $choice['id'] ?>"
                                class="mt-1.5 w-32 rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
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
            </div>
            <?php endif; ?>

            <div class="mt-4 flex items-center justify-between border-t border-slate-100 pt-3 dark:border-slate-800">
                <span class="text-xs text-slate-400">Prices shown per month; billed <?= $this->e($item['billing_cycle_label']) ?> upfront.</span>
                <button type="button" data-apply="<?= $this->e($lineId) ?>" class="rounded-lg border border-slate-300 px-4 py-1.5 text-xs font-semibold transition hover:border-brand-500 hover:text-brand-600 dark:border-slate-700">Update</button>
            </div>
        </div>
        <?php endforeach; ?>
    </div>


    <!-- Promo + totals -->
    <div class="mt-6 rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        <form data-promo-form class="flex gap-2">
            <input type="text" name="promo_code" value="<?= $this->e((string) ($promo ?? '')) ?>" placeholder="Have a coupon code?"
                class="min-w-0 flex-1 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800">
            <button type="submit" class="rounded-lg border border-slate-300 px-4 text-sm font-semibold dark:border-slate-700">Apply</button>
        </form>
        <dl class="mt-5 space-y-2 text-sm">
            <div class="flex justify-between"><dt class="text-slate-500">Subtotal</dt><dd><?= $this->e($f['items_total'] ?? '') ?></dd></div>
            <?php if (($summary['discount_amount'] ?? 0) > 0): ?>
                <div class="flex justify-between text-emerald-600"><dt>Discount<?= !empty($summary['promo']['code']) ? ' (' . $this->e($summary['promo']['code']) . ')' : '' ?></dt><dd>-<?= $this->e($f['discount'] ?? '') ?></dd></div>
            <?php endif; ?>
            <?php if (($summary['tax_total'] ?? 0) > 0): ?>
                <div class="flex justify-between"><dt class="text-slate-500"><?= $this->e($summary['tax_name'] ?: 'Tax') ?></dt><dd><?= $this->e($f['tax'] ?? '') ?></dd></div>
            <?php endif; ?>
        </dl>
    </div>
    <?php endif; ?>
</div>

<?php if (!empty($items)): ?>
<!-- Sticky total + continue bar -->
<div class="fixed inset-x-0 bottom-0 z-30 border-t border-slate-200 bg-white/95 backdrop-blur dark:border-slate-800 dark:bg-slate-900/95">
    <div class="mx-auto flex max-w-3xl items-center justify-between gap-4 px-4 py-3 sm:px-6">
        <div>
            <div class="text-lg font-extrabold">Total: <?= $this->e($f['total'] ?? '') ?></div>
            <div class="text-xs text-slate-400">Due today &middot; taxes included where applicable</div>
        </div>
        <a href="<?= $this->e(url('checkout/information')) ?>" class="rounded-xl bg-brand-600 px-8 py-3 text-sm font-semibold text-white shadow-lg shadow-brand-600/30 transition hover:bg-brand-700">Continue</a>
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

    function collect(card){
        var payload = { line_id: card.getAttribute('data-line'), config: {} };
        var period = card.querySelector('[data-period]');
        payload.billing_cycle = period ? period.value : '';
        var domain = card.querySelector('[data-domain-input]');
        if (domain) { payload.domain = domain.value.trim(); }
        card.querySelectorAll('[data-config]').forEach(function (el) {
            var cid = el.getAttribute('data-config');
            if (el.tagName === 'SELECT') {
                if (el.value && el.value !== '0') { payload.config[cid] = { optionid: el.value, qty: 1 }; }
            } else { // quantity input
                payload.config[cid] = { optionid: el.getAttribute('data-optionid'), qty: parseInt(el.value || '1', 10) };
            }
        });
        return payload;
    }

    function applyCard(card){
        post('cart/update', collect(card)).then(function (res) {
            if (res.ok && res.body.success) { window.location.reload(); }
            else { toast((res.body && res.body.message) || 'Could not update cart', 'error'); }
        }).catch(function () { toast('Network error', 'error'); });
    }

    document.querySelectorAll('[data-line]').forEach(function (card) {
        var period = card.querySelector('[data-period]');
        if (period) { period.addEventListener('change', function () { applyCard(card); }); }

        var applyBtn = card.querySelector('[data-apply]');
        if (applyBtn) { applyBtn.addEventListener('click', function () { applyCard(card); }); }

        var searchBtn = card.querySelector('[data-domain-search]');
        var input = card.querySelector('[data-domain-input]');
        var result = card.querySelector('[data-domain-result]');
        var domainBox = card.querySelector('[data-domain-box]');
        var freeDomain = !!(domainBox && domainBox.getAttribute('data-free-domain') === '1');
        var curPrefix = domainBox ? (domainBox.getAttribute('data-cur-prefix') || '') : '';
        var curSuffix = domainBox ? (domainBox.getAttribute('data-cur-suffix') || '') : '';
        function freeLabel(){ return curPrefix + '0' + curSuffix + '/yr'; }
        if (searchBtn && input && result) {
            searchBtn.addEventListener('click', function () {
                var domain = input.value.trim();
                if (!domain) { result.innerHTML = '<span class="text-rose-600">Enter a domain to search.</span>'; return; }
                result.innerHTML = '<span class="text-slate-400">Checking ' + domain + '…</span>';
                post('api/domain/search', { domain: domain }).then(function (res) {
                    if (!res.ok || !res.body.success) { result.innerHTML = '<span class="text-rose-600">' + ((res.body && res.body.message) || 'Search failed') + '</span>'; return; }
                    var r = res.body.result;
                    if (r.available) {
                        var price;
                        if (freeDomain) {
                            // Plan includes a free domain for 1 year on this term.
                            price = ' — <span class="font-semibold text-emerald-600">' + freeLabel() + '</span> <span class="text-xs text-slate-400 line-through">' + (r.price ? ((r.currency ? r.currency + ' ' : '') + r.price) : '') + '</span>';
                        } else {
                            price = r.price ? ' — ' + (r.currency ? r.currency + ' ' : '') + r.price : '';
                        }
                        result.innerHTML = '<span class="font-semibold text-emerald-600">' + r.domain + ' is available</span>' + price + ' ' +
                            '<button type="button" data-domain-use class="ml-2 rounded bg-brand-600 px-3 py-1 text-xs font-semibold text-white">Use this domain</button>';
                        var useBtn = result.querySelector('[data-domain-use]');
                        if (useBtn) { useBtn.addEventListener('click', function () { input.value = r.domain; applyCard(card); }); }
                    } else {
                        result.innerHTML = '<span class="font-semibold text-rose-600">' + r.domain + ' is already taken.</span>';
                    }
                }).catch(function () { result.innerHTML = '<span class="text-rose-600">Network error</span>'; });
            });
        }

        var laterBtn = card.querySelector('[data-domain-later]');
        if (laterBtn && input) {
            laterBtn.addEventListener('click', function () { input.value = ''; applyCard(card); });
        }
    });
})();
</script>
<?php $this->endSection(); ?>
