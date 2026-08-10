<?php
/**
 * Order-level domain settings: nameservers + registrant address.
 *
 * WHMCS stores both of these on the ORDER (tblorders.nameservers and
 * tblorders.contactid), not per domain, so they are edited once here and applied
 * to every domain in the cart. Presenting them per-domain would let the customer
 * enter values that could not be honoured.
 *
 * @var \DedicatedCart\Core\View $this
 * @var \DedicatedCart\Cart\DomainConfig $settings
 * @var string $billing_contact Human summary of the billing address
 * @var int $domain_count
 */
use DedicatedCart\Cart\DomainConfig;

use function DedicatedCart\Support\countries;

$nsMode  = $settings->nameserverMode;
$ns      = array_values($settings->nameservers);
$useBill = $settings->useBillingContact;
$contact = $settings->contact;
$count   = (int) ($domain_count ?? 1);
$plural  = $count > 1;
?>
<div class="mt-5 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900 sm:p-6"
     data-domain-settings
     x-data="{ open: false, nsMode: '<?= $this->e($nsMode) ?>', useBilling: <?= $useBill ? 'true' : 'false' ?> }">

    <button type="button" @click="open = !open" class="flex w-full items-center justify-between gap-3 text-left">
        <span class="min-w-0">
            <span class="flex items-center gap-2 text-sm font-bold">
                <svg class="h-5 w-5 flex-none text-brand-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path d="M4 7h16M4 12h16M4 17h10"/></svg>
                Nameservers &amp; registrant details
            </span>
            <span class="mt-0.5 block text-xs text-slate-400">
                <?= $nsMode === DomainConfig::NS_CUSTOM ? 'Custom nameservers' : 'Our default nameservers' ?>
                ·
                <?= $useBill ? 'registrant same as billing address' : 'custom registrant address' ?>
                <?= $plural ? ' · applies to all ' . $count . ' domains' : '' ?>
            </span>
        </span>
        <svg class="h-4 w-4 flex-none text-slate-400 transition" :class="open && 'rotate-180'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M6 9l6 6 6-6"/></svg>
    </button>

    <div x-show="open" x-cloak x-transition class="mt-4 space-y-6 border-t border-dashed border-slate-200 pt-4 dark:border-slate-700">

        <!-- Nameservers -->
        <div>
            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Nameservers</p>
            <div class="mt-2 space-y-2">
                <label class="flex cursor-pointer items-start gap-2.5 text-sm">
                    <input type="radio" name="domain-nsmode" value="default" x-model="nsMode" data-domain-ns-mode
                        <?= $nsMode === DomainConfig::NS_DEFAULT ? 'checked' : '' ?>
                        class="mt-0.5 h-4 w-4 flex-none border-slate-300 text-brand-600">
                    <span><span class="font-medium">Use our default nameservers</span><span class="block text-xs text-slate-400">Recommended — we point your domain at your hosting automatically.</span></span>
                </label>
                <label class="flex cursor-pointer items-start gap-2.5 text-sm">
                    <input type="radio" name="domain-nsmode" value="custom" x-model="nsMode" data-domain-ns-mode
                        <?= $nsMode === DomainConfig::NS_CUSTOM ? 'checked' : '' ?>
                        class="mt-0.5 h-4 w-4 flex-none border-slate-300 text-brand-600">
                    <span><span class="font-medium">Use my own nameservers</span><span class="block text-xs text-slate-400">Enter at least two nameservers.</span></span>
                </label>
            </div>

            <div x-show="nsMode === 'custom'" x-cloak class="mt-3 grid gap-2 sm:grid-cols-2">
                <?php for ($i = 0; $i < DomainConfig::MAX_NAMESERVERS; $i++): ?>
                    <input type="text" data-domain-ns="<?= $i + 1 ?>" value="<?= $this->e($ns[$i] ?? '') ?>"
                        placeholder="ns<?= $i + 1 ?>.example.com<?= $i > 1 ? ' (optional)' : '' ?>"
                        autocapitalize="off" spellcheck="false" autocomplete="off"
                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                <?php endfor; ?>
            </div>
        </div>

        <!-- Registrant address -->
        <div>
            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Registrant (domain contact)</p>
            <label class="mt-2 flex cursor-pointer items-start gap-2.5 text-sm">
                <input type="checkbox" data-domain-use-billing x-model="useBilling" class="mt-0.5 h-4 w-4 flex-none rounded border-slate-300 text-brand-600">
                <span>
                    <span class="font-medium">Same as my billing address</span>
                    <span class="block text-xs text-slate-400">
                        <?php if (trim((string) ($billing_contact ?? '')) !== ''): ?>
                            <?= $this->e((string) $billing_contact) ?>
                        <?php else: ?>
                            We will use the billing address you enter at checkout.
                        <?php endif; ?>
                    </span>
                </span>
            </label>

            <div x-show="!useBilling" x-cloak class="mt-3 grid gap-3 sm:grid-cols-2">
                <?php
                $fields = [
                    'firstname'   => ['label' => 'First name', 'type' => 'text'],
                    'lastname'    => ['label' => 'Last name', 'type' => 'text'],
                    'companyname' => ['label' => 'Company (optional)', 'type' => 'text'],
                    'email'       => ['label' => 'Email', 'type' => 'email'],
                    'address1'    => ['label' => 'Address line 1', 'type' => 'text', 'wide' => true],
                    'address2'    => ['label' => 'Address line 2 (optional)', 'type' => 'text', 'wide' => true],
                    'city'        => ['label' => 'City', 'type' => 'text'],
                    'state'       => ['label' => 'State / Region', 'type' => 'text'],
                    'postcode'    => ['label' => 'Postal code', 'type' => 'text'],
                    'phonenumber' => ['label' => 'Phone', 'type' => 'tel'],
                ];
                foreach ($fields as $name => $meta): ?>
                    <div class="<?= !empty($meta['wide']) ? 'sm:col-span-2' : '' ?>">
                        <label class="text-xs font-medium text-slate-500"><?= $this->e($meta['label']) ?></label>
                        <input type="<?= $this->e($meta['type']) ?>" data-domain-contact="<?= $this->e($name) ?>"
                            value="<?= $this->e((string) ($contact[$name] ?? '')) ?>"
                            class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                    </div>
                <?php endforeach; ?>
                <div>
                    <label class="text-xs font-medium text-slate-500">Country</label>
                    <select data-domain-contact="country" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                        <?php $selCountry = strtoupper((string) ($contact['country'] ?? '')); ?>
                        <option value="">Select a country</option>
                        <?php foreach (countries() as $code => $name): ?>
                            <option value="<?= $this->e($code) ?>" <?= $selCountry === $code ? 'selected' : '' ?>><?= $this->e($name) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <p class="text-xs text-slate-400 sm:col-span-2">
                    Registries require accurate contact details. Inaccurate information can lead to the domain being suspended.
                </p>
            </div>
        </div>

        <div class="flex items-center gap-3">
            <button type="button" data-domain-settings-save
                class="rounded-lg bg-brand-600 px-4 py-2 text-xs font-semibold text-white transition hover:bg-brand-700">
                Save<?= $plural ? ' for all ' . $count . ' domains' : '' ?>
            </button>
            <?php if ($plural): ?>
                <span class="text-xs text-slate-400">These settings apply to every domain in this order.</span>
            <?php endif; ?>
        </div>
    </div>
</div>
