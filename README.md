# Gokatale POS

Multi-restaurant (SaaS) point of sale and restaurant management, built on the Restora
(iRestora PLUS, CodeIgniter 3) code base. Restaurants sign up on the website, get a free trial,
and pay a monthly or yearly subscription. The platform owner runs everything from the
super-admin panel.

## What's in it

| Area | Where |
| --- | --- |
| Restaurant features: POS, kitchen display, tables, waiters, menu, modifiers, inventory and recipes, purchases, suppliers, expenses, reports, printers, QR self-ordering, reservations, loyalty | Restora controllers in `application/controllers` (unchanged behaviour, scoped by `company_id`) |
| Marketing website, pricing, self-signup, welcome page | `Site` controller, `application/views/gokatale/site` |
| Super-admin panel: restaurants, subscriptions, payments, plans, support tickets, app releases, announcements, platform settings | `Superadmin` controller, `/superadmin` |
| API for the Windows till and the mobile app | `Api_v1` and `Api_v1_sync`, `/api/v1/...`, see [docs/API.md](docs/API.md) |
| Platform helpers: tenant provisioning, subscription state, API tokens | `application/helpers/gk_helper.php` |
| Schema migrations | `application/libraries/Gk_migrator.php`, run with `php index.php gk_cli migrate` |
| Styles (emerald and saffron theme) | `assets/gokatale/gk.css` |

### Multi-tenancy

Each restaurant is a row in `tbl_companies`. Every tenant table carries `company_id` (and
`outlet_id` for branch data). Company `1` is the platform owner, and new restaurants copy their
default settings from it. Logins are scoped to one restaurant: email addresses are unique across
the platform, and PIN login needs the restaurant code (`tbl_companies.slug`).

### Subscriptions

`tbl_companies.subscription_ends_at` is the source of truth. Statuses: `trial`, `active`,
`grace` (a few days after a missed renewal), `expired` and `suspended`. Payments are stored in
`tbl_payment_histories` with the billing period. Gokatale also keeps Restora's own access fields
(`access_day`, `payment_clear`) in step, so Restora's unchanged login check blocks an expired
restaurant. The API refuses expired restaurants with HTTP 402.

Run this daily from cron so statuses stay current:

```
php index.php gk_cli expire_subscriptions
```

### Built for large data

* Composite indexes lead with the tenant column, then the date (`company_id, outlet_id, sale_date`), see migration `m20261209_3_scale_indexes`.
* New Gokatale tables use `BIGINT` keys and have no foreign keys, so the large ones can later be range-partitioned by date or moved to their own database without code changes.
* Offline sync is idempotent (`gk_sync_receipts`), so a till that retries never creates a duplicate sale.

## Run it locally (Windows, XAMPP)

1. Create the database and load the schema and seed:
   ```
   C:\xampp\mysql\bin\mysql.exe -uroot -e "CREATE DATABASE gokatale CHARACTER SET utf8mb4"
   C:\xampp\mysql\bin\mysql.exe -uroot gokatale < database\schema.sql
   C:\xampp\mysql\bin\mysql.exe -uroot gokatale < database\seed.sql
   ```
2. Apply any newer migrations and create your super-admin login:
   ```
   php index.php gk_cli migrate
   php index.php gk_cli superadmin you@example.com "AStrongPassword"
   ```
3. Start the development server:
   ```
   php -S 127.0.0.1:8090 server.php
   ```
4. Open http://127.0.0.1:8090 for the website, `/signup` to create a test restaurant, and
   `/superadmin` (after logging in at `/Authentication/index`) for the admin panel.

Database settings come from environment variables, with local defaults:
`GK_DB_HOST` (127.0.0.1), `GK_DB_USER` (root), `GK_DB_PASS` (empty), `GK_DB_NAME` (gokatale).
Set `GK_APP_URL` (for example `https://gokatale.com`) when running behind a proxy.

## Deploying

Apache with the included `.htaccess`, or Nginx with `try_files $uri $uri/ /index.php?/$uri;`.
Point the web root at this folder, set the `GK_DB_*` variables, import `database/schema.sql`
and `database/seed.sql`, then run the two `gk_cli` commands above and add the daily cron job.

## Busy days and many devices

- One login works on the web, the desktop till and the phone app at the same time. Each device
  gets its own token; signing in on one never signs another out.
- Saving a sale takes a lock on its sale number, so a till that retries while the first try is
  still saving cannot create a second copy, and a database deadlock between tills is retried.
  The API also locks on `client_uid`. Load test on a laptop: 500 sale pushes from three devices,
  40 at a time, with 100 deliberate retries: 400 sales, no duplicates, no failures.
- Expense, purchase, waste and payment lists show the last 30 days (pick any dates) and at most
  1,500 rows. With 60,000 expenses the page went from 51 s to 1.4 s. Sales lists page on the server.
- A web till asks for all its news in one call (`Sale/getWaiterOrders`): every 15 seconds in a restaurant, every 30 in a shop,
  less often when nobody touches it. Add new things to that call instead of a new timer: the website has a daily limit of
  requests. The cart is sent only while a customer screen is open.
- Scripts and styles carry the time of their last change (`legacy/application/hooks/Gk_asset_versions.php`), so browsers keep them.
- Indexes cover the tables every order touches; sessions have a primary key.
- Production: PHP-FPM with enough workers (about 2 per CPU core to start), OPcache on, MariaDB
  `innodb_buffer_pool_size` at about half the RAM, and `max_connections` above the PHP worker
  count. The built-in `php -S` server handles one request at a time: use it only for development.

## Roadmap

* Phase 1 (done): SaaS core, signup and trials, super-admin panel, API v1, branding, tenant fixes.
* Phase 2: online subscription payments (Yo! Payments mobile money and card), billing emails and
  WhatsApp reminders, support desk inside the restaurant back office, plan limits enforced on
  outlets and staff, Windows till switched to `/api/v1`, a full tenant-isolation audit of the
  Restora controllers.
* Phase 3: Flutter mobile app (owner dashboard, waiter ordering, support chat), partitioning of
  the largest sales tables, read replica for reports.
