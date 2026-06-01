# Dedicated Server Billing &amp; Ordering Cart

A fully custom dedicated‑server ordering experience (inspired by MilesWeb / Hostinger /
Liquid Web / OVHcloud) that **replaces the default WHMCS order form** while keeping
WHMCS as the billing, invoicing, client‑management, payment and provisioning backend.

It runs as a standalone PHP application on its own subdomain (e.g. `cart.domain.com`)
and integrates with WHMCS **directly** — by bootstrapping `init.php`, using the
**Capsule ORM**, WHMCS model/helper functions and WHMCS **hooks**.

> **No WHMCS External API, Internal API or remote API requests are used anywhere.**
> Every operation talks to the same WHMCS database / core code in‑process.

---

## Highlights

| Area | What it does |
|------|--------------|
| **Catalogue** | Lists dedicated servers from `tblproducts` / `tblpricing` with CPU, RAM, storage, bandwidth, location, price &amp; billing cycle. Search, filter, sort and compare. |
| **Configurator** | Renders WHMCS configurable options (`tblproductconfigoptions*`): RAM/storage upgrades, additional IPs, control panels, OS, backups, DDoS protection, managed services — with **live AJAX pricing**. |
| **Cart** | Custom session + database cart (`custom_cart`): add / remove / reconfigure, promo codes (`tblpromotions`), tax (`tbltax`), multi‑item checkout. |
| **Customer area** | Registration into `tblclients` / `tblusers`, login via WHMCS bcrypt credentials, native WHMCS password reset, and **single sign‑on** with the WHMCS client area. |
| **Checkout** | 4 steps — customer info → billing address → review → payment. Creates `tblorders`, `tblhosting`, `tblhostingconfigoptions`, `tblinvoices`, `tblinvoiceitems`. |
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
│   ├── Cart/                  # CartManager, CartItem, PriceCalculator, AbandonedCartService
│   ├── Controllers/           # Storefront + checkout + payment controllers
│   │   └── Admin/             # Admin dashboard controllers
│   ├── Core/                  # Application, Router, Request, Response, View, Session, Container…
│   ├── Http/Middleware/       # VerifyCsrf, RequireAuth, RequireAdmin, ThrottleRequests
│   ├── Models/                # Eloquent models for the custom tables
│   ├── Payments/              # GatewayConfig, RazorpayGateway, PayPalGateway
│   ├── Security/              # Csrf, RateLimiter, Validator
│   ├── Support/               # helper functions (env, config, e, url, logger…)
│   └── WHMCS/                 # Bootstrap, Auth, ClientService, ProductService,
│                              # PricingService, ConfigOptionService, OrderService,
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
