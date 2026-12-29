# Gokatale POS API v1

Base URL: `https://<your-domain>/api/v1`. Requests and responses are JSON. Every response has
`"ok": true|false`, and errors carry `"error"` with a message you can show to the user.

Authenticate with `Authorization: Bearer <token>`. Get a token from `POST /auth/login`.
Tokens last 180 days, and the restaurant owner or the platform admin can revoke them.

| HTTP code | Meaning |
| --- | --- |
| 401 | Missing, expired or revoked token, or wrong login details. Log in again. |
| 402 | The restaurant's subscription has ended or it is suspended. `subscription` explains why. When the business was deleted by the platform, `removed` is `waiting` (it can still be restored; keep unsent sales and keep trying) or `erased` (gone for good). |
| 403 | The user may not use this outlet or endpoint. |
| 422 | Missing or invalid input. |

## Auth

### POST /auth/login

Email and password (owner, manager, cashier):
```json
{ "email": "owner@example.com", "password": "secret", "device_name": "Front till", "device_type": "desktop", "app_version": "3.0.0" }
```
Or restaurant code and PIN (staff on a shared till):
```json
{ "restaurant_code": "mamas-kitchen", "pin": "1234", "device_type": "android" }
```
`device_type` is one of `desktop`, `android`, `ios`, `web`. Optional `outlet_id` picks the outlet.

Response:
```json
{ "ok": true, "token": "gk_...", "token_type": "Bearer",
  "user": { "id": 47, "name": "Jane", "role": "Admin", "designation": "Owner", "outlet_id": 5 },
  "restaurant": { "id": 5, "name": "Mama's Kitchen", "code": "mamas-kitchen", "currency": "UGX", "precision": 0, "timezone": "Africa/Kampala" },
  "outlets": [ { "id": 5, "outlet_name": "Mama's Kitchen" } ],
  "subscription": { "status": "trial", "ends_at": "2026-12-23", "days_left": 14, "can_use": true } }
```

### POST /auth/logout
Revokes the token used for the call.

### GET /me
The same profile as the login response, without a new token.

Both responses include `permissions`: `["*"]` for an admin, otherwise the role's `function-parentId` strings (for example `view-291`), the same list the back office checks. Apps should hide what the role does not allow. Changes the restaurant admin makes to a role apply on the next request.

### GET /subscription
Plan, limits, status and the mobile money payment instructions set by the platform admin.

## Point of sale

All POS endpoints accept `outlet_id` (query or body). If it is missing or not allowed for the
user, the token's outlet is used.

### GET /pos/bootstrap
Everything a till needs to sell offline for one outlet: `company` (tax, rounding, printing and
service-charge settings), `outlet`, `categories`, `menus`, `modifiers`, `menu_modifiers`,
`kitchens`, `kitchen_categories`, `printers`, `areas`, `tables`, `payment_methods`,
`denominations`, `staff` and `customers`. Pass `customers_since=2026-12-01 00:00:00` to fetch
only new customers.

### POST /pos/sales
Stores a paid sale. The body wraps the same order object Restora's web POS builds (see
`rojey-desktop/src/order.js` for the field list):
```json
{ "client_uid": "till1-000123", "outlet_id": 5, "order": { "sale_no": "A-000123", "items": [ ... ], "total_payable": "25000", ... } }
```
* `client_uid` must be unique per sale on the device. Sending the same sale again returns
  `"duplicate": true` with the original `sale_id`, so retries are safe.
* The cashier is always the token's user, whatever `user_id` the order contains.
* Stock deduction, payments, kitchen tickets and receipts run through Restora's own code.

Response `201`: `{ "ok": true, "duplicate": false, "sale_id": 3, "sale_no": "A-000123" }`

### POST /pos/orders
Same body. Sends a running (unpaid) order to the kitchen.

### GET /customers?q=&page=
Search customers by name or phone, 50 per page.

### POST /customers
`{ "name": "John", "phone": "+2567...", "email": "", "address": "" }`. If the phone number
already exists, the existing customer id comes back with `"existing": true`.

## Reports

Report endpoints need an admin, or a role that includes at least one report. Others get 403.

### GET /sales?from=YYYY-MM-DD&to=YYYY-MM-DD&page=
Sales headers for the outlet, 100 per page.

### GET /reports/summary?date=YYYY-MM-DD&outlet_id=
For the owner's phone: order count, sales, tax, discounts and money owed; payments by method;
top 10 items; sales by hour. Without `outlet_id` it covers every outlet the user can see.

## Support and updates

### GET /support/tickets, POST /support/tickets
Create with `{ "subject": "...", "message": "...", "category": "printing", "priority": "normal|high|urgent" }`.
The list response also returns the support WhatsApp number.

### GET /support/tickets/{id}, POST /support/tickets/{id}
Read the conversation, or reply with `{ "message": "..." }`.

### GET /announcements
Active notices from the platform (maintenance, new features).

### GET /app/update?platform=windows|android|ios&version=2.8.0&device_id=...&channel=stable|beta  (no token needed)
```json
{ "ok": true, "update_available": true, "mandatory": false, "current": "2.8.0",
  "latest": { "version": "2.9.0", "channel": "stable", "download_url": "https://...",
              "sha256": "...", "size": 99640775, "notes": "...", "published_at": "..." } }
```
- `mandatory` is true when the release is marked as forced, or the app is older than the newest
  release's "oldest version still allowed".
- `device_id` should be a stable id per device. It places the device in a fixed bucket for
  staged rollouts (a release at 20% reaches about one device in five). Without it the IP is used.
- `channel=beta` also offers beta releases; the default is stable only.

Releases are published by the super admin under **App releases**: upload the file (its size and
SHA-256 are measured), paste a link, or import the newest Setup .exe from the desktop GitHub repo.

**How each app should update**
- **Windows till:** checks every 10 minutes, downloads in the background, verifies size and
  SHA-256, then installs silently when the till is idle and reopens signed in. If the server has
  no release (or no `/api/v1`), it falls back to the GitHub releases of the desktop repo.
- **Android (sideloaded APK):** check on start and every few hours; download `download_url`,
  verify `sha256`, then open the APK with the package installer (needs the
  `REQUEST_INSTALL_PACKAGES` permission). Show a blocking screen when `mandatory` is true.
- **Android and iOS from the stores:** publish the store link as `download_url`; the app opens it.
  On Android, Google Play In-App Updates can be used instead (immediate flow when `mandatory`).

### GET /app/config  (no token needed)
Platform name, support WhatsApp, phone and email, currency and server time.

## Legacy desktop endpoints

`/IR_api/desktop_*` (used by the Rojey desktop app) now require the same bearer token, and
the restaurant and outlet always come from the token. The old waiter-app endpoints in
`IR_api` are switched off on the SaaS (HTTP 410) because they looked users up across every
restaurant. A single-restaurant install can switch them back on with `GK_LEGACY_WAITER_API=1`.
