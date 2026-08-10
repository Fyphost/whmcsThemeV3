# Installation Guide

This guide sets up the Dedicated Server Cart on `cart.domain.com`, connected to an
existing WHMCS installation. The cart talks to WHMCS **in‑process** (via `init.php`
and Capsule) — there is no API key to create and no remote calls.

> Throughout, replace paths/domains with your own:
> - WHMCS root: `/var/www/whmcs`  (contains `init.php`, `configuration.php`)
> - Cart root: `/var/www/cart`     (this repository)
> - Cart URL: `https://cart.domain.com`
> - WHMCS client area URL: `https://my.domain.com`

---

## 1. Requirements

- PHP **8.1+** (8.2/8.3 recommended) with `pdo_mysql`, `curl`, `openssl`, `json`, `mbstring`
- Composer 2
- An existing **WHMCS 8.x** install on the same server (so the cart can include `init.php`)
- MySQL/MariaDB access (the cart reuses the WHMCS database)
- Razorpay and/or PayPal Checkout gateways configured in WHMCS

The cart **must run on the same server / filesystem** as WHMCS because it bootstraps
WHMCS directly. Putting it on a subdomain that shares the parent domain
(e.g. `cart.domain.com` + `my.domain.com` under `*.domain.com`) also enables
seamless single sign‑on via a shared session cookie.

---

## 2. Get the code &amp; install dependencies

```bash
cd /var/www/cart
composer install --no-dev --optimize-autoloader
```

---

## 3. Create the custom database tables

The cart only adds three tables; everything else reuses WHMCS tables.

```bash
mysql -u <whmcs_db_user> -p <whmcs_db_name> < database/schema.sql
```

This creates `custom_cart`, `custom_cart_recovery` and `custom_activity_logs`.

---

## 4. Configure the environment

```bash
cp .env.example .env
```

Edit `.env`:

| Variable | Notes |
|----------|-------|
| `APP_URL` | `https://cart.domain.com` |
| `APP_KEY` | Generate: `php -r "echo bin2hex(random_bytes(24));"` |
| `WHMCS_PATH` | Absolute path to the WHMCS root (folder with `init.php`). |
| `WHMCS_URL` | Public client‑area URL, e.g. `https://my.domain.com`. |
| `SESSION_COOKIE_DOMAIN` | Shared parent domain with a leading dot, e.g. `.domain.com`. Required for SSO. |
| `DB_USE_WHMCS_CONFIG` | Leave `true` to read DB credentials straight from WHMCS `configuration.php`. |
| `RAZORPAY_*` / `PAYPAL_*` | Optional overrides; by default credentials are read from the WHMCS gateway modules (see step 8). |
| `ADMIN_ALLOWED_USERS` | Comma‑separated WHMCS admin usernames allowed into `/admin`. |

> **DB credentials:** with `DB_USE_WHMCS_CONFIG=true`, the cart uses the same Capsule
> connection WHMCS sets up from `configuration.php`. You normally do **not** need to
> set `DB_*` values.

---

## 5. Point the web server at `public/`

The document root for `cart.domain.com` **must** be the `public/` directory.

### Apache

```apache
<VirtualHost *:443>
    ServerName cart.domain.com
    DocumentRoot /var/www/cart/public

    <Directory /var/www/cart/public>
        AllowOverride All
        Require all granted
    </Directory>

    # ... your SSL config ...
</VirtualHost>
```

`public/.htaccess` (included) handles front‑controller rewriting, HTTPS redirect and
security headers. Ensure `mod_rewrite` and `mod_headers` are enabled.

### Nginx + PHP‑FPM

```nginx
server {
    listen 443 ssl http2;
    server_name cart.domain.com;
    root /var/www/cart/public;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    }

    # Block dotfiles / sensitive files
    location ~ /\.(?!well-known) { deny all; }
}
```

Make `storage/` writable by the web server:

```bash
chmod -R 775 storage
chown -R www-data:www-data storage
```

---

## 6. Install the WHMCS hooks

Copy (or symlink) the hook files into your WHMCS hooks directory so order /
invoice / provisioning / signup / abandoned‑cart automation fires:

```bash
cp /var/www/cart/hooks/*.php /var/www/whmcs/includes/hooks/
```

Tell the hooks where the cart lives (for the abandoned‑cart processor) by setting an
environment variable for the WHMCS cron/PHP process, **or** edit the default in
`hooks/dedicatedcart_helpers.php`:

```php
// hooks/dedicatedcart_helpers.php
return $env !== false && $env !== '' ? rtrim($env, '/') : '/var/www/cart';
```

The hook files registered:

| File | Hook point | Purpose |
|------|-----------|---------|
| `after_order_creation.php` | `AfterShoppingCartCheckout` | staff notification + conversion analytics |
| `invoice_paid.php` | `InvoicePaid` | mark cart converted, log revenue, provisioning runs (WHMCS) |
| `service_creation.php` | `AfterModuleCreate`, `AcceptOrder` | log provisioning status |
| `client_registration.php` | `ClientAdd` | welcome email + signup analytics |
| `abandoned_cart.php` | `AfterCronJob`, `DailyCronJob` | abandoned‑cart detection + reminders |

---

## 7. Single sign‑on (SSO) between cart &amp; WHMCS

Two mechanisms work together:

1. **Shared session cookie** — set `SESSION_COOKIE_DOMAIN=.domain.com` so the cart's
   session is visible to WHMCS on the same parent domain. A customer logged into
   WHMCS is detected by the cart, and vice‑versa.
2. **WHMCS AutoAuth** — for the "Go to client area" button. Enable AutoAuth in WHMCS
   and set `$api_access_key` in `configuration.php`:

   ```php
   $api_access_key = 'a-long-random-secret';
   ```

   The cart signs a `dologin.php` URL with this key (`sha1(email+timestamp+key)`),
   logging the customer straight into the WHMCS client area.

---

## 8. Payment gateways

Configure the gateways **in WHMCS** (Setup → Payments → Payment Gateways):

- **Razorpay** — activate the WHMCS Razorpay module with your Key ID + Key Secret.
- **PayPal** — activate the PayPal Checkout module (`paypalcheckout`) with your
  Client ID + Secret (set Sandbox on/off as needed).

The cart reads these credentials directly from `tblpaymentgateways`. If the cart's DB
user can't read them, set the `RAZORPAY_*` / `PAYPAL_*` values in `.env` as a fallback.

### Webhooks (recommended, for reliability)

- **Razorpay** → add a webhook pointing at
  `https://cart.domain.com/payment/razorpay/webhook`, subscribe to
  `payment.captured` / `order.paid`, and set `RAZORPAY_WEBHOOK_SECRET` in `.env`.
- **PayPal** → add a webhook at
  `https://cart.domain.com/payment/paypal/webhook`, subscribe to
  `PAYMENT.CAPTURE.COMPLETED`, and set `PAYPAL_WEBHOOK_ID` in `.env`.

All callbacks and webhooks are signature‑verified before an invoice is marked paid.

---

## 9. Configure dedicated‑server products in WHMCS

1. **Products/Services** → create your dedicated server products (type *Dedicated/VPS Server*
   or *Other*), set pricing and billing cycles.
2. Add a spec block to each product **description**:

   ```
   [specs]{"cpu":"AMD EPYC 7402P","ram":"64 GB","storage":"2 × 1.92TB NVMe","bandwidth":"Unmetered","location":"London, UK"}[/specs]
   Then your normal marketing description here.
   ```

3. Create **Configurable Options** groups (RAM upgrades, Storage, Additional IPs,
   Control Panels, OS, Backups, DDoS Protection, Managed Services), assign them to the
   products, and set per‑cycle pricing. The configurator renders them automatically.
4. (Optional) Create **Promotions** in WHMCS — promo codes are validated against
   `tblpromotions`.
5. (Optional) Configure **Tax Rules** (Setup → Payments → Tax Configuration) — the
   cart applies WHMCS level‑1/level‑2 tax based on the client's country/state.

---

## 10. Configure domain registration

Domain registration is a second order type in the same cart, reusing the same account,
billing, review and payment steps.

1. **Configuration → System Settings → Domain Pricing** — add every TLD you want to
   sell and set **Register** (and ideally **Renew**) prices for each term you offer,
   **in every currency you accept**. A TLD with no configured registration price is
   treated as "not offered" and is rejected at the cart.
2. Enable the **ID Protection** addon on the TLDs where you want to offer WHOIS
   privacy. The cart offers it **free** and pre‑selected wherever it is enabled.
3. Assign a **registrar module** (Configuration → System Settings → Domain Registrars)
   so WHMCS can register the domain once the invoice is paid. The cart creates the
   `tbldomains` record in `Pending`; WHMCS handles the registrar call as usual.
4. Set your **default nameservers** (Configuration → System Settings → General
   Settings → Domains) — these are used unless the customer supplies their own.
5. Confirm the whois/availability endpoint in `.env`:

   ```
   DOMAIN_API_URL=https://getapi-whois.fyphost.net
   DOMAIN_API_KEY=
   ```

Optional tuning:

| Variable | Default | Purpose |
|----------|---------|---------|
| `DOMAIN_PRICING_SOURCE` | `api` | `api` reads prices via WHMCS `GetTLDPricing` through in‑process `localAPI()` (recommended). `db` reads `tbldomainpricing`/`tblpricing` directly. |
| `DOMAIN_FREE_PRIVACY` | `true` | WHOIS privacy is free. Set `false` to charge the WHMCS ID‑protection price (read from Domain Pricing; if it cannot be resolved the addon is withdrawn rather than given away). |
| `DOMAIN_MAX_PER_REQUEST` | `10` | Max domains verified per request (each costs one whois lookup). |
| `DOMAIN_MAX_IN_CART` | `20` | Max domain lines per order. |
| `DOMAIN_LOOKUP_BUDGET_SECONDS` | `45` | Total time one request may spend waiting on whois lookups. |

Premium domains are always rejected: they are priced by the registry, not by your TLD
price table, so selling one at the standard price would under‑charge by design.

**Test it** with a multi‑domain link — repeat `domain` for each name:

```
https://cart.domain.com/cart?domain=example.in&domain=example.com&domain=example.online
```

Availability is checked before anything is added; taken or unsupported names are listed
on the cart page with the reason. Optional link parameters: `period`, `privacy=0`,
`ns1`…`ns5`, `currency`.

---

## 11. Schedule the abandoned‑cart worker

Either rely on the WHMCS cron (the `abandoned_cart.php` hook runs every cron pass) or
add a dedicated cron entry for tighter timing:

```cron
*/15 * * * * php /var/www/cart/bin/console abandoned-cart:run >> /var/log/cart-cron.log 2>&1
# weekly cleanup of old converted carts
0 3 * * 0 php /var/www/cart/bin/console cart:gc 30 >> /var/log/cart-cron.log 2>&1
```

Tune behaviour in `.env`:

```
ABANDONED_CART_AFTER_MINUTES=60
ABANDONED_CART_MAX_REMINDERS=3
ABANDONED_CART_REMINDER_GAP_HOURS=24
```

---

## 12. Access the admin dashboard

Visit `https://cart.domain.com/admin/login` and sign in with a WHMCS **admin**
account (username must be in `ADMIN_ALLOWED_USERS`). The dashboard provides orders,
customers, analytics and abandoned‑cart recovery.

---

## 13. Production checklist

- [ ] `APP_ENV=production`, `APP_DEBUG=false`
- [ ] `APP_KEY` set to a long random value
- [ ] HTTPS enforced (the cart processes payments)
- [ ] `storage/` writable, but **not** web‑accessible (only `public/` is the docroot)
- [ ] WHMCS hooks copied and `DEDICATED_CART_PATH` set
- [ ] Razorpay/PayPal webhooks configured + secrets set
- [ ] AutoAuth key set for SSO
- [ ] Cron scheduled for abandoned‑cart processing
- [ ] (Optional) Replace the Tailwind CDN with a compiled stylesheet for best performance

---

## Troubleshooting

| Symptom | Fix |
|---------|-----|
| *"WHMCS init.php not found"* | Set `WHMCS_PATH` to the correct absolute WHMCS root. |
| *"Dependencies are not installed"* | Run `composer install` in the cart root. |
| Products don't appear | Ensure they're **not** hidden/retired in WHMCS and have pricing in your default currency. |
| Specs blank | Add the `[specs]{...}[/specs]` block to the product description. |
| *"We do not currently offer .xyz registrations"* | Add the TLD with a **Register** price in Domain Pricing, in the cart's active currency. |
| Domain prices look wrong or missing | Check every term is priced in **all** currencies, then try `DOMAIN_PRICING_SOURCE=db` (or back to `api`) and compare. |
| Domain privacy option not shown | Enable the **ID Protection** addon for that TLD in Domain Pricing; some registries don't support it. |
| Only the last domain in a multi‑domain link is added | The link must repeat the key (`?domain=a&domain=b`), not use `?domain=a,b` inside another parameter. Both repeated and `domain[]=` forms work. |
| Domain stays *Pending* after payment | Assign a registrar module to the TLD and check WHMCS's automation/cron and order‑accept settings. |
| SSO not working | Check `SESSION_COOKIE_DOMAIN` is the shared parent domain (leading dot) and AutoAuth/`$api_access_key` is set. |
| Payment not marked paid | Verify gateway credentials, check `storage/logs/`, confirm webhook secrets. |
| 419 / page expired | CSRF token expired — refresh the page (cookies must be allowed). |

Logs are written to `storage/logs/app-YYYY-MM-DD.log`.
