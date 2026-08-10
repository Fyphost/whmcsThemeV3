# Dedicated Server Billing &amp; Ordering Cart

A fully custom dedicated‑server ordering experience (inspired by MilesWeb / Hostinger /
Liquid Web / OVHcloud) that **replaces the default WHMCS order form** while keeping
WHMCS as the billing, invoicing, client‑management, payment and provisioning backend.

It runs as a standalone PHP application on its own subdomain (e.g. `cart.domain.com`)
and integrates with WHMCS **directly** — by bootstrapping `init.php`, using the
**Capsule ORM**, WHMCS model/helper functions and WHMCS **hooks**.

> **Almost everything runs in‑process** against the same WHMCS database and core code —
> no HTTP round trips for orders, invoices, clients, products or pricing.
>
> Two deliberate exceptions, both because the in‑process path cannot do the job:
>
> - **Domain TLD pricing** is read via WHMCS's own `GetTLDPricing` through the
>   **in‑process `localAPI()`** call. WHMCS packs the ten registration terms into generic
>   `tblpricing` columns using an internal convention, so the documented API is the only
>   version‑stable way to read domain prices correctly. Still no HTTP request and no
>   credentials; set `DOMAIN_PRICING_SOURCE=db` to force the direct‑SQL reader.
> - **Client‑area SSO** uses the WHMCS **remote API** (`CreateSsoToken`), which requires
>   `WHMCS_API_IDENTIFIER` / `WHMCS_API_SECRET`, because SSO tokens cannot be minted
>   safely from raw SQL.

---

## Highlights

| Area | What it does |
|------|--------------|
| **Catalogue** | Lists dedicated servers from `tblproducts` / `tblpricing` with CPU, RAM, storage, bandwidth, location, price &amp; billing cycle. Search, filter, sort and compare. |
| **Configurator** | Renders WHMCS configurable options (`tblproductconfigoptions*`): RAM/storage upgrades, additional IPs, control panels, OS, backups, DDoS protection, managed services — with **live AJAX pricing**. |
| **Cart** | Custom session + database cart (`custom_cart`): add / remove / reconfigure, promo codes (`tblpromotions`), tax (`tbltax`), multi‑item checkout. Products and domains can be mixed in one cart. |
| **Domain registration** | Register **multiple domains at once** from a single link, with availability verified before anything enters the cart. Per‑domain registration term and **free WHOIS privacy**, plus order‑level nameservers and registrant address. Creates real `tbldomains` records. See [Domain registration](#domain-registration). |
| **Customer area** | Registration into `tblclients` / `tblusers`, login via WHMCS bcrypt credentials, native WHMCS password reset, and **single sign‑on** with the WHMCS client area. |
| **Checkout** | 4 steps — customer info → billing address → review → payment. Creates `tblorders`, `tblhosting`, `tblhostingconfigoptions`, `tbldomains`, `tblinvoices`, `tblinvoiceitems`. |
| **Payments** | **Razorpay** (UPI / cards / net banking / wallets) and **PayPal** (Checkout + subscriptions), reusing the credentials configured in the WHMCS gateway modules, with signature/webhook verification. |
| **Hooks** | After order creation, invoice paid, service creation, client registration and abandoned cart. |
| **Admin** | Custom dashboard: orders (pending / active / failed), customers, analytics (revenue, conversion rate, AOV) and abandoned‑cart recovery. |
| **Abandoned cart** | Detects idle carts, saves their state and sends spaced reminder emails with a one‑click recovery link. |
| **UI** | Tailwind CSS, mobile responsive, dark / light mode, AJAX cart updates. |
| **Security** | CSRF tokens, output escaping (XSS), rate limiting, ORM‑parameterised queries (SQL‑injection safe) and verified payment callbacks. |

---

## Architecture

```
Browser ──▶ public/index.php (front controller)
                │
                ├─ bootstrap/app.php   → autoload + .env + config
                │
                └─ Core\Application
                     ├─ boots WHMCS  (app/WHMCS/Bootstrap → init.php → Capsule)
                     ├─ Router → Middleware (CSRF / Auth / Admin / Throttle)
                     └─ Controllers
                          ├─ WHMCS\*Service  (Capsule queries against WHMCS tables)
                          ├─ Cart\*          (session + custom_cart engine)
                          └─ Payments\*      (Razorpay / PayPal)
WHMCS cron ──▶ includes/hooks/* (our hook files) ──▶ analytics + abandoned cart
```

The cart **shares the WHMCS database**. It only creates three custom tables
(`custom_cart`, `custom_cart_recovery`, `custom_activity_logs`); everything else
reuses existing WHMCS tables.

---

## Folder structure

```
.
├── app/
│   ├── Admin/                 # AnalyticsService (dashboard metrics)
│   ├── Cart/                  # CartManager, CartItem, DomainConfig, PriceCalculator,
│   │                          # DomainCartService, AbandonedCartService
│   ├── Catalog/               # ProductType classification
│   ├── Domain/                # DomainSearchService (whois), DomainVerifier
│   ├── Controllers/           # Storefront + checkout + payment controllers
│   │   └── Admin/             # Admin dashboard controllers
│   ├── Core/                  # Application, Router, Request, Response, View, Session, Container…
│   ├── Http/Middleware/       # VerifyCsrf, RequireAuth, RequireAdmin, ThrottleRequests
│   ├── Models/                # Eloquent models for the custom tables
│   ├── Payments/              # GatewayConfig, RazorpayGateway, PayPalGateway
│   ├── Security/              # Csrf, RateLimiter, Validator
│   ├── Support/               # helper functions (env, config, e, url, logger…)
│   └── WHMCS/                 # Bootstrap, Auth, ClientService, ProductService,
│                              # PricingService, DomainPricingService,
│                              # ConfigOptionService, OrderService,
│                              # PromotionService, TaxService
├── bin/console                # CLI worker (abandoned-cart:run, cart:gc)
├── bootstrap/app.php          # application bootstrap
├── config/
│   ├── config.php             # configuration (reads .env)
│   └── routes.php             # route definitions
├── database/schema.sql        # custom tables
├── hooks/                     # WHMCS hook files (copy into includes/hooks/)
├── public/                    # web root (index.php, .htaccess, assets/)
├── storage/                   # logs + cache (rate limiter)
├── views/                     # Tailwind PHP templates
├── composer.json
├── .env.example
├── README.md
└── INSTALL.md                 # step-by-step setup
```

See [`INSTALL.md`](INSTALL.md) for full setup instructions.

---

## Quick start

```bash
composer install
cp .env.example .env           # then edit values
mysql whmcs < database/schema.sql
# point cart.domain.com web root at ./public
cp hooks/* /path/to/whmcs/includes/hooks/
```

Configure WHMCS dedicated‑server **products** with pricing and configurable options,
add a `[specs]{...}[/specs]` block to each product description (see INSTALL), then
browse to `https://cart.domain.com`.

---

## Domain registration

Domains are a second **order type** in the same cart. They reuse the existing
account, billing, review and payment flow unchanged — the only additions are the
domain‑specific settings below. A cart may hold domains only, products only, or both.

### Multi‑domain links

Several domains can be ordered from one URL by repeating `domain`:

```
https://cart.domain.com/cart?domain=dokecom.in&domain=dokecom.com&domain=dokecom.online
```

`/domains?...` and `/order?...` accept the same parameters. PHP normally collapses a
repeated query parameter to its last value, so `Request::queryList()` parses the raw
query string to recover every occurrence. The bracketed form (`domain[]=a&domain[]=b`)
and a single comma‑separated value also work.

Optional parameters:

| Parameter | Meaning | Default |
|-----------|---------|---------|
| `period` (or `years`) | Registration term in years (1–10) | shortest offered |
| `privacy` | `0` to opt out of free WHOIS privacy | on where supported |
| `ns1` … `ns5` | Custom nameservers (≥ 2 required) | our default nameservers |
| `currency` | Currency code, e.g. `INR` | client / default currency |

Domains from a link are **merged** into the cart: a name already present keeps the
settings the customer chose, nothing they added by hand is removed, and the redirect to
a clean `/cart` means a refresh never re-adds anything.

### Availability is verified before adding

Every domain passes `Domain\DomainVerifier` before it can enter the cart, cheapest
check first:

1. **Syntax** — normalised (scheme/`www`/path stripped) and validated.
2. **TLD offered** — the extension must have configured pricing in WHMCS.
3. **Availability** — a live whois lookup must report it registerable; taken names are
   rejected.
4. **Premium** — premium names are priced by the registry, not by your TLD price table,
   so they are always rejected rather than sold at the standard price.

A lookup that cannot be completed is reported as *unverified* rather than assumed
available. Each rejected domain gets its own reason on the cart page, so a link with a
mix of free and taken names adds the free ones and explains the rest. A name already
included free with a hosting plan is refused too, so it can never be paid for twice.

Availability is checked again **immediately before the order is created**, because a
cart can sit for days or be restored from an abandoned‑cart email. Anything no longer
available is removed and the customer is sent back to review rather than being charged
for a name that would fail at the registrar.

Because each domain costs one blocking whois lookup, a request is capped by count
(`DOMAIN_MAX_PER_REQUEST`, default 10), by cart size (`DOMAIN_MAX_IN_CART`, default 20)
and by total time spent waiting (`DOMAIN_LOOKUP_BUDGET_SECONDS`, default 45). The search
and add endpoints are rate limited.

### Registration settings

Settings are split by what WHMCS can actually store, so what the customer sees is always
what gets registered.

**Per domain** (`tbldomains` has a column for each):

| Setting | Behaviour |
|---------|-----------|
| **Registration period** | 1–10 years, limited to the terms priced in WHMCS. Multi‑year savings are computed against the real 1‑year rate — never fabricated. |
| **WHOIS privacy** | Free and pre‑selected wherever the registry supports ID protection; can be turned off, and `?privacy=0` opts out from the link. Set `DOMAIN_FREE_PRIVACY=false` to charge the WHMCS ID‑protection price instead — if that price cannot be resolved the addon is withdrawn rather than given away. |

**Per order** — WHMCS stores these on `tblorders`, not per domain, so they are edited
once for the whole cart and applied to every domain in it:

| Setting | Behaviour |
|---------|-----------|
| **Nameservers** | Our defaults, or custom `ns1`–`ns5` (at least two valid hostnames, punycode allowed). |
| **Registrant address** | *Same as my billing address* by default (uses the WHMCS client profile). Otherwise a separate registrant contact is collected, validated against registry‑required fields, and written to `tblcontacts` with `tblorders.contactid` pointing at it. |

### Pricing

TLD prices always come from **your WHMCS configuration**, never from the whois
upstream, so the cart can never quote a price you do not sell at.

WHMCS packs the ten registration terms into generic `tblpricing` columns, and that
packing is an internal convention. `DOMAIN_PRICING_SOURCE=api` (the default) therefore
reads pricing through WHMCS's own documented `GetTLDPricing`, invoked **in‑process via
`localAPI()`** — no HTTP request, no credentials, same database. Set
`DOMAIN_PRICING_SOURCE=db` to use the direct `tbldomainpricing`/`tblpricing` reader
instead.

**The paid domain attached to a hosting plan is now priced server‑side too.** Previously
the browser posted a `domain_price` alongside the chosen domain and that value was
charged, which meant a customer could set their own price; the fallback was also a
hard‑coded per‑currency figure rather than your WHMCS pricing. The hint is now ignored and
the charge is resolved from WHMCS domain pricing for the domain's TLD. A TLD with no
configured registration price cannot be invoiced, so the name is attached to the service
without a charge instead of billing an unverifiable amount.

### What gets written

Each domain line creates a `tbldomains` row (`type = Register`, `registrationperiod`,
`idprotection`, `Pending`) plus a `DomainRegister` invoice item, in the **same order and
invoice** as any products, with `registrar` populated from the TLD's configured module so
WHMCS automation can actually register it. `expirydate` is deliberately left for the
registrar to fill in. Custom nameservers go to `tblorders.nameservers` (WHMCS's native
location) and the full settings to `tblorders.orderdata` as JSON, and
`AfterShoppingCartCheckout` now carries `DomainIDs` alongside `ServiceIDs`. Writes are
filtered against the live schema, so they stay compatible across WHMCS versions.

Renewals use the configured **renew** price for the term (falling back to the
registration price) rather than re‑billing a promotional first‑term rate.

---

## Product spec convention

Hardware specs aren't first‑class WHMCS columns, so add a small JSON block to each
product's **description** in WHMCS:

```
[specs]{"cpu":"Intel Xeon E-2386G (6c/12t)","ram":"32 GB DDR4 ECC","storage":"2 × 960GB NVMe","bandwidth":"30 TB","location":"Mumbai, IN"}[/specs]
```

Anything after `[/specs]` is shown as the marketing description. If the block is
omitted, the cart falls back to parsing `Label: value` lines and the product group
name for location.

---

## License

Proprietary — built for Fyphost. Not for redistribution.
