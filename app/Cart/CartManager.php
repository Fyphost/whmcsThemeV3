<?php

declare(strict_types=1);

namespace DedicatedCart\Cart;

use DedicatedCart\Core\Session;
use DedicatedCart\Models\Cart as CartModel;
use DedicatedCart\WHMCS\Auth;
use Throwable;

/**
 * The cart engine. Holds the working set of CartItems, mirrors them into the
 * PHP session for speed and into the custom_cart table for persistence,
 * abandoned-cart recovery and cross-device continuity for logged-in clients.
 */
final class CartManager
{
    private const SESSION_KEY = 'cart_state';

    /** @var array<int,CartItem> */
    private array $items = [];
    private ?string $promoCode = null;
    private int $currencyId = 0;
    private bool $loaded = false;

    private string $contextIp = '';
    private string $contextUserAgent = '';

    public function __construct(
        private Session $session,
        private PriceCalculator $calculator,
        private Auth $auth
    ) {
    }

    public function setRequestContext(string $ip, string $userAgent): void
    {
        $this->contextIp = $ip;
        $this->contextUserAgent = $userAgent;
    }

    private function load(): void
    {
        if ($this->loaded) {
            return;
        }
        $this->loaded = true;

        $state = $this->session->get(self::SESSION_KEY);

        // First request of a logged-in client with no session cart: try to
        // restore a previously persisted cart from the database.
        if (!is_array($state) && $this->auth->check()) {
            $state = $this->loadFromDatabase();
        }

        if (is_array($state)) {
            $this->currencyId = (int) ($state['currency_id'] ?? 0);
            $this->promoCode = $state['promo_code'] ?? null;
            foreach (($state['items'] ?? []) as $itemData) {
                $item = CartItem::fromArray($itemData);
                $this->items[$item->lineId] = $item;
            }
        }
    }

    /**
     * @return array<string,mixed>|null
     */
    private function loadFromDatabase(): ?array
    {
        try {
            $clientId = $this->auth->id();
            $record = CartModel::where('client_id', $clientId)
                ->where('status', CartModel::STATUS_ACTIVE)
                ->orderBy('updated_at', 'desc')
                ->first();
            return $record ? $record->data() : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * @param array<int,array{configid:int,optionid:int,qty:int}> $selections
     */
    public function add(int $productId, string $cycle, array $selections = [], string $domain = '', int $qty = 1): string
    {
        $this->load();
        $item = new CartItem(CartItem::newLineId(), $productId, $cycle, $selections, $domain, max(1, $qty));
        $this->items[$item->lineId] = $item;
        $this->persist();
        return $item->lineId;
    }

    /**
     * @param array<int,array{configid:int,optionid:int,qty:int}> $selections
     */
    public function updateItem(string $lineId, string $cycle, array $selections, string $domain = ''): bool
    {
        $this->load();
        if (!isset($this->items[$lineId])) {
            return false;
        }
        $item = $this->items[$lineId];
        // Domain lines are configured through updateDomain(); the product-line
        // payload would otherwise wipe their registration settings.
        if ($item->isDomain()) {
            return false;
        }
        $item->billingCycle = $cycle;
        $item->configSelections = $selections;
        $item->domain = $domain;
        $this->persist();
        return true;
    }

    // -----------------------------------------------------------------------
    // Domain registration lines
    // -----------------------------------------------------------------------

    /**
     * Add a domain registration to the cart. Callers MUST have verified the
     * domain with Domain\DomainVerifier first - this method assumes the name is
     * valid, offered and available.
     *
     * Adding a domain that is already in the cart updates that line instead of
     * creating a duplicate, so re-opening a multi-domain link is idempotent.
     */
    public function addDomain(string $domain, ?DomainConfig $config = null): string
    {
        $this->load();

        $domain = strtolower(trim($domain));
        $existing = $this->domainLine($domain);
        if ($existing !== null) {
            if ($config !== null) {
                $existing->domainConfig = $config;
                $this->persist();
            }
            return $existing->lineId;
        }

        $item = CartItem::domain($domain, $config);
        $this->items[$item->lineId] = $item;
        $this->persist();

        return $item->lineId;
    }

    /**
     * Replace the registration settings of a domain line.
     */
    public function updateDomain(string $lineId, DomainConfig $config): bool
    {
        $this->load();
        $item = $this->items[$lineId] ?? null;
        if ($item === null || !$item->isDomain()) {
            return false;
        }
        $item->domainConfig = $config;
        $this->persist();
        return true;
    }

    /**
     * Apply one set of nameservers and one registrant contact to EVERY domain
     * line.
     *
     * WHMCS stores nameservers and the registrant contact on the ORDER
     * (tblorders.nameservers / tblorders.contactid), not per domain, so a cart
     * cannot express different values per domain. Keeping every line in sync
     * means whatever the customer sees is exactly what gets registered, instead
     * of silently applying the first domain's settings to the rest.
     *
     * @param array<int,string> $nameservers
     * @param array<string,string> $contact
     */
    public function applyDomainSettingsToAll(
        string $mode,
        array $nameservers,
        bool $useBillingContact,
        array $contact
    ): int {
        $this->load();
        $changed = 0;
        foreach ($this->items as $item) {
            if (!$item->isDomain()) {
                continue;
            }
            $current = $item->domainConfig();
            $item->domainConfig = new DomainConfig(
                $current->registrationPeriod,
                $current->idProtection,
                $current->dnsManagement,
                $current->emailForwarding,
                $mode,
                $nameservers,
                $useBillingContact,
                $contact
            );
            $changed++;
        }
        if ($changed > 0) {
            $this->persist();
        }
        return $changed;
    }

    /**
     * The shared (order-level) domain settings, taken from the first domain
     * line. Returns defaults when the cart holds no domains.
     */
    public function domainSettings(): DomainConfig
    {
        $domains = $this->domainItems();
        return $domains === [] ? new DomainConfig() : $domains[0]->domainConfig();
    }

    /**
     * Domain names attached to PRODUCT lines (e.g. a plan's free domain), so the
     * same name is never also sold as a paid registration.
     *
     * @return array<int,string>
     */
    public function productDomainNames(): array
    {
        $this->load();
        $names = [];
        foreach ($this->items as $item) {
            if ($item->isProduct() && trim($item->domain) !== '') {
                $names[] = strtolower(trim($item->domain));
            }
        }
        return $names;
    }

    /**
     * @return array<int,CartItem>
     */
    public function domainItems(): array
    {
        $this->load();
        return array_values(array_filter($this->items, static fn (CartItem $i) => $i->isDomain()));
    }

    public function hasDomain(string $domain): bool
    {
        return $this->domainLine($domain) !== null;
    }

    public function domainLine(string $domain): ?CartItem
    {
        $this->load();
        $domain = strtolower(trim($domain));
        foreach ($this->items as $item) {
            if ($item->isDomain() && $item->domain === $domain) {
                return $item;
            }
        }
        return null;
    }

    /**
     * Drop every domain line, leaving product lines untouched. Used when a
     * multi-domain link is opened so the cart mirrors exactly the requested set
     * without stacking duplicates on refresh.
     */
    public function clearDomains(): void
    {
        $this->load();
        $removed = false;
        foreach ($this->items as $lineId => $item) {
            if ($item->isDomain()) {
                unset($this->items[$lineId]);
                $removed = true;
            }
        }
        if ($removed) {
            $this->persist();
        }
    }

    /**
     * Domain names currently in the cart.
     *
     * @return array<int,string>
     */
    public function domainNames(): array
    {
        return array_map(static fn (CartItem $i) => $i->domain, $this->domainItems());
    }

    public function remove(string $lineId): bool
    {
        $this->load();
        if (!isset($this->items[$lineId])) {
            return false;
        }
        unset($this->items[$lineId]);
        $this->persist();
        return true;
    }

    public function clear(): void
    {
        $this->load();
        $this->items = [];
        $this->promoCode = null;
        $this->session->forget(self::SESSION_KEY);
        $this->deleteDatabaseCart();
    }

    public function applyPromo(string $code): void
    {
        $this->load();
        $this->promoCode = trim($code);
        $this->persist();
    }

    public function removePromo(): void
    {
        $this->load();
        $this->promoCode = null;
        $this->persist();
    }

    public function promoCode(): ?string
    {
        $this->load();
        return $this->promoCode;
    }

    public function setCurrency(int $currencyId): void
    {
        $this->load();
        $this->currencyId = $currencyId;
        $this->persist();
    }

    public function currencyId(): int
    {
        $this->load();
        return $this->currencyId;
    }

    /**
     * @return array<int,CartItem>
     */
    public function items(): array
    {
        $this->load();
        return array_values($this->items);
    }

    public function count(): int
    {
        $this->load();
        return count($this->items);
    }

    public function isEmpty(): bool
    {
        return $this->count() === 0;
    }

    public function getItem(string $lineId): ?CartItem
    {
        $this->load();
        return $this->items[$lineId] ?? null;
    }

    /**
     * Full priced summary. Uses the current client (if any) for tax.
     *
     * @param array<string,mixed>|null $clientOverride
     * @return array<string,mixed>
     */
    public function summary(?array $clientOverride = null): array
    {
        $this->load();
        $client = $clientOverride ?? $this->auth->client();
        $promo = $this->promoCode ? ['code' => $this->promoCode] : null;
        return $this->calculator->summarize($this->items(), $promo, $this->currencyId, $client);
    }

    /**
     * Serialize the cart into the session and the custom_cart table.
     */
    public function persist(): void
    {
        $state = [
            'items'       => array_map(static fn (CartItem $i) => $i->toArray(), array_values($this->items)),
            'promo_code'  => $this->promoCode,
            'currency_id' => $this->currencyId,
        ];
        $this->session->set(self::SESSION_KEY, $state);
        $this->persistToDatabase($state);
    }

    /**
     * @param array<string,mixed> $state
     */
    private function persistToDatabase(array $state): void
    {
        try {
            $client = $this->auth->client();
            $summary = $this->summary($client);

            $payload = [
                'client_id'     => $this->auth->id(),
                'cart_data'     => json_encode($state, JSON_UNESCAPED_SLASHES),
                'item_count'    => (int) $summary['item_count'],
                'cart_total'    => (float) $summary['total'],
                'currency_id'   => (int) $summary['currency']['id'],
                'email'         => $client['email'] ?? null,
                'ip_address'    => $this->contextIp,
                'user_agent'    => mb_substr($this->contextUserAgent, 0, 255),
                'last_activity' => date('Y-m-d H:i:s'),
                'status'        => CartModel::STATUS_ACTIVE,
            ];

            $record = CartModel::firstOrNew(['session_id' => session_id()]);
            // Don't resurrect a converted cart.
            if ($record->exists && $record->status === CartModel::STATUS_CONVERTED) {
                return;
            }
            $record->fill($payload);
            $record->session_id = session_id();
            $record->save();
        } catch (Throwable $e) {
            // Persistence is best-effort; the session copy is authoritative.
        }
    }

    private function deleteDatabaseCart(): void
    {
        try {
            CartModel::where('session_id', session_id())->delete();
        } catch (Throwable $e) {
            // ignore
        }
    }

    /**
     * Mark the persisted cart as converted after a successful order.
     */
    public function markConverted(int $orderId): void
    {
        try {
            CartModel::where('session_id', session_id())->update([
                'status'   => CartModel::STATUS_CONVERTED,
                'order_id' => $orderId,
            ]);
        } catch (Throwable $e) {
            // ignore
        }
        $this->items = [];
        $this->promoCode = null;
        $this->session->forget(self::SESSION_KEY);
    }

    /**
     * Replace cart contents from a persisted cart (abandoned-cart recovery).
     *
     * @param array<string,mixed> $state
     */
    public function restoreState(array $state): void
    {
        $this->items = [];
        $this->currencyId = (int) ($state['currency_id'] ?? 0);
        $this->promoCode = $state['promo_code'] ?? null;
        foreach (($state['items'] ?? []) as $itemData) {
            $item = CartItem::fromArray($itemData);
            $this->items[$item->lineId] = $item;
        }
        $this->loaded = true;
        $this->persist();
    }
}
