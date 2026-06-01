<?php
/**
 * Renders a single WHMCS configurable option.
 *
 * @var \DedicatedCart\Core\View $this
 * @var array<string,mixed> $option
 * @var array<string,mixed> $currency
 */

/** Format the "from" recurring price of a choice as a hint. */
$priceHint = function (array $choice) use ($currency): string {
    $from = $choice['pricing']['from'] ?? null;
    if (!$from || (float) $from['amount'] == 0.0) {
        return 'Free';
    }
    return '+ ' . ($currency['prefix'] ?? '') . number_format((float) $from['amount'], 2) . ($currency['suffix'] ?? '') . '/' . strtolower($from['label']);
};
$type = (int) $option['type'];
$configId = (int) $option['id'];
?>

<?php if ($type === 1): /* dropdown */ ?>
    <select data-config-id="<?= $configId ?>"
        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800">
        <?php foreach ($option['choices'] as $choice): ?>
            <option value="<?= (int) $choice['id'] ?>"><?= $this->e($choice['name']) ?> &mdash; <?= $this->e($priceHint($choice)) ?></option>
        <?php endforeach; ?>
    </select>

<?php elseif ($type === 2): /* radio */ ?>
    <div class="space-y-2">
        <?php $first = true; foreach ($option['choices'] as $choice): ?>
            <label class="flex cursor-pointer items-center justify-between rounded-lg border border-slate-200 px-3 py-2 text-sm transition has-[:checked]:border-brand-500 has-[:checked]:bg-brand-50 dark:border-slate-700 dark:has-[:checked]:bg-brand-900/20">
                <span class="flex items-center gap-2">
                    <input type="radio" name="config_<?= $configId ?>" data-config-id="<?= $configId ?>" value="<?= (int) $choice['id'] ?>" <?= $first ? 'checked' : '' ?> class="text-brand-600 focus:ring-brand-500">
                    <?= $this->e($choice['name']) ?>
                </span>
                <span class="text-slate-500"><?= $this->e($priceHint($choice)) ?></span>
            </label>
        <?php $first = false; endforeach; ?>
    </div>

<?php elseif ($type === 3): /* yes / no */ ?>
    <?php $choice = $option['choices'][0] ?? null; if ($choice): ?>
        <label class="flex cursor-pointer items-center justify-between rounded-lg border border-slate-200 px-3 py-2 text-sm dark:border-slate-700">
            <span class="flex items-center gap-2">
                <input type="checkbox" data-config-id="<?= $configId ?>" value="<?= (int) $choice['id'] ?>" class="rounded text-brand-600 focus:ring-brand-500">
                Enable
            </span>
            <span class="text-slate-500"><?= $this->e($priceHint($choice)) ?></span>
        </label>
    <?php endif; ?>

<?php elseif ($type === 4): /* quantity */ ?>
    <?php $choice = $option['choices'][0] ?? null; if ($choice): ?>
        <div class="flex items-center justify-between rounded-lg border border-slate-200 px-3 py-2 dark:border-slate-700">
            <input type="number" min="<?= (int) $option['qtyminimum'] ?>" <?= (int) $option['qtymaximum'] > 0 ? 'max="' . (int) $option['qtymaximum'] . '"' : '' ?>
                value="<?= (int) max(0, $option['qtyminimum']) ?>"
                data-quantity-for="<?= $configId ?>" data-optionid="<?= (int) $choice['id'] ?>"
                class="w-24 rounded-md border border-slate-300 bg-white px-2 py-1 text-sm dark:border-slate-600 dark:bg-slate-800">
            <span class="text-sm text-slate-500"><?= $this->e($priceHint($choice)) ?> each</span>
        </div>
    <?php endif; ?>
<?php endif; ?>
