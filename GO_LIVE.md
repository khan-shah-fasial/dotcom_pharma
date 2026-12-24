# Go-live readiness

Goal: going live means filling in `.env` with live keys and nothing else.
Audit date: 2026-12-03, branch `sabir/go-live-readiness`.

Status: ✅ fixed on this branch · ⏳ to do in code · 👤 needs a decision or a person · 🖥️ server task at deploy

---

## 1. Critical security (fixed on this branch)

| # | Problem | Status |
|---|---|---|
| S1 | `POST /import-data` was public with no CSRF check. It unzipped an uploaded file into `public/uploads` and ran an uploaded SQL file, so anyone could take over the server and database. | ✅ Route, CSRF exception and `HomeController::import_data` removed |
| S2 | `POST /update` and `/purchase_code` were outside the admin group. `/update` unzips an "update package" over the code base, and anyone could upload a zip through the public uploader (S3), so anyone could take over the server. | ✅ Now `auth` + `admin` only |
| S3 | `/aiz-uploader/*` needed no login, and `upload_dir` came from the request (`../` allowed). | ✅ Needs login; folder must sit under `uploads/` |
| S4 | Razorpay callback: signed in whichever `user_id` the browser put in the payment `notes`, and skipped the signature check when the payment was already captured, which is the default. Paying ₹1 with `user_id` set to the admin's id signed you in as admin. Old payments could also be replayed against new orders. | ✅ Signature always checked; payment must belong to an order this site created, for the same amount, used once; the user comes from the server |
| S5 | App API `api/v2/*/success` and `api/v2/online-pay/success` are public and mark orders paid or credit **any user's wallet with any amount** straight from the request, with no gateway call. | ✅ Blocked: app-API gateway URLs answer 404 unless listed in `PAYMENT_GATEWAYS_API` (empty) |
| S6 | Callbacks for ~30 unused gateways (PayHere, nGenius, SSLCommerz, bKash …) were live. They work without keys, and several mark orders paid from request data. | ✅ Any gateway not in `PAYMENT_GATEWAYS` (default `payumoney,razorpay`) answers 404 |
| S7 | Public GET URLs ran one-off data jobs: `/set-category`, `/insert_product_variant_forcefully`, `/convert_*`, `/migrate_attribute_values`, `/update_seller_id_in_orders/{a}/{b}`. Also `/test-otp` (dumped the session) and `/create-storage-link`. | ✅ Removed |
| S8 | Cron URLs were open whenever `CRON_TOKEN` was empty; `/send-cart-reminder-emails` had no token at all. A token was also written in a code comment. | ✅ `cron.token` middleware; refused when the token is unset, except locally |
| S9 | `shop.sql` (database dump), `tmp_schema_probe.php`, `error_log` and the testing reports were in git. The project root is the web root, so on the server they can be downloaded. | ✅ Taken out of git and git-ignored. 🖥️ Delete them from the server |
| S10 | The web root is the project root, `.htaccess` is git-ignored, and nothing in the repo blocks `/.env`, `/.env.live-backup`, `/storage/logs/*.log` or `/demo/db-backup/*.sql`. | ✅ Template `deploy/root.htaccess`. 🖥️ Install it on the server and check the URLs listed at its top |

## 2. "Swap the keys" blockers

| # | Problem | Status |
|---|---|---|
| K1 | `.env.example` had a real `APP_KEY`, `APP_DEBUG=true`, and only half of the keys the code reads (279 used, 142 listed). | ✅ Rewritten for production; each switchable key marked SWAP |
| K2 | Surepass GSTIN/IEC/Aadhaar/passport checks were hardcoded to the production host, while DigiLocker used `.env`. A sandbox token could not be tested, and the host could not be switched. | ✅ `SUREPASS_BASE_URL` |
| K3 | The currency-rates job read `EXCHANGERATES_API_KEY2`; `.env` sets `EXCHANGERATE_API_KEY` and the old example said `EXCHANGERATE_API_KEY2`. The key was never found. | ✅ Accepts all three names; the template uses `EXCHANGERATESAPI_KEY` |
| K4 | Cart-reminder email loaded its images from `dotcompharma.webtesting.pw`. | ✅ Uses `static_asset()` |
| K5 | Brevo sender name/address hardcoded. | ✅ `BREVO_SENDER_NAME` / `BREVO_SENDER_EMAIL` |
| K6 | Couriers (Delhivery, Blue Dart, DHL) | ✅ Already switch by `*_ENV`; no change needed |
| K7 | PayU test vs live follows the **Sandbox mode** switch in the admin (`payumoney_sandbox` setting), not `.env`. | 👤 Turn sandbox off in Admin › Payment Methods at go-live |
| K8 | The "live" `.env.live-backup` has `APP_ENV=development`, `APP_DEBUG=true`, `APP_URL=http://127.0.0.1`, and a DigiLocker callback on `pharm-vet-easy.webtesting.pw` (another site). | 👤 Build the production `.env` from the new `.env.example` |
| K9 | 823 `env()` calls outside `config/` (CMS design: the admin panel writes `.env`). `php artisan config:cache` would make them all return null. | 🖥️ **Never run `config:cache`** in production. Leave it uncached |
| K10 | Contact email differs across the site: header "Need help?" uses `info@dotcompharmaindia.com`, Brevo sends from `info@dotcompharma.com`. | 👤 Which domain is live? |

## 3. Still to fix in code (⏳)

| # | Problem | Why it matters |
|---|---|---|
| C1 | App API payment success endpoints (S5) are blocked, not fixed. | Only matters if the mobile app takes online payments. Each one must check with the gateway before it is listed in `PAYMENT_GATEWAYS_API` |
| C2 | `EncryptCookies` is switched off in the `web` middleware group. | The remember-me cookie is stored in plain text. Turning it back on logs everyone out once and may affect JS-read cookies, so test it first |
| C3 | PayU success checks the hash, but not that the amount equals the order total or that the transaction id is unused. | Defence in depth (the hash already covers amount and order id) |
| C4 | 21 addon controllers are missing (Affiliate, POS, Delivery Boy, Auction, Wholesale, Club Points, MyFatoorah, Paytm, PhonePe …) but their routes are loaded, and `php artisan route:list` crashes. | Those URLs give 500 errors; `routes/*.php` for uninstalled addons should not be loaded |
| C5 | `form-enquiry/gst-details`, `utilities/ifsc-lookup` and the OTP send/resend URLs are public with no rate limit. | Surepass and SMS calls cost money per request; add `throttle` |
| C6 | `composer.lock` is git-ignored. | The server can install different package versions from the ones tested. Commit the lock and deploy with `composer install --no-dev` |
| C7 | Debugbar and Ignition are dev packages. If the server runs `composer install` without `--no-dev` and `APP_DEBUG=true`, `/_debugbar` and `/_ignition` show queries and allow actions. | 🖥️ `--no-dev` plus `APP_DEBUG=false` |
| C8 | `RazorpayController` returned raw exception text to the browser (fixed). Other controllers still return `$e->getMessage()` in JSON. | Leaks internals; tidy up gradually |

## 4. Business decisions still open (👤, from MASTER_SYNC_CHECKLIST.md)

F19 Batch Master vs sold lots · F23 Discount Master not applied anywhere · F20/F21 GST rate: product vs HSN Master (42 products differ) · F25/F26 role-price % maths · F27 storefront price by customer type · F43 series reaching its last bill no. · F48 store the CGST/SGST/IGST split on the order · E2E-2 orders above the credit limit.

## 5. Data clean-up before go-live (👤 / 🖥️)

- **Database work after every pull (from 2026-12-24), one line:** `php artisan migrate --force && php artisan sqlupdates:run --force`. The first part adds missing tables and columns (structure only). The second runs the data files named in `sqlupdates/run_list.txt`, each once per database, and records them in `sql_update_runs`. Take a database backup first. Covered this way: the order columns for Discount Master, coupon code and points, the product id indexes, and `notification_type_wallet_reward.sql`.
- Still by hand, once, if not already done on live: the round 1–3 cleanup files (`master_category_brand_cleanup.sql`, `customer_transport_cleanup.sql`, `attribute_sizechart_cleanup.sql`). They remove and correct rows, so they are not in the run list until someone decides they should run on live. Then any `sqlupdates/v*.sql` newer than the live database.
- Before deploying, check the Amountwise and Couponwise rows in Discount Master: from this version every running one takes money off real bills.
- Delete test orders `UITEST-1001…1004` and tax rows `UAT-G12`/`UAT-EX`; fix bad state rows, add Ladakh.
- 128 placeholder GST numbers and 15 GSTIN/state mismatches (`report_gstin_state_mismatch.sql`).
- Move the logins kept in the `user_name_passwords` notes (F30) into a password manager.
- 47 admin and storefront screens still need a click-through (⏳ UI boxes).

## 6. Deploy checklist (🖥️)

1. Merge the `sabir/*` branches into `main` (main is ~800 commits behind) and deploy from `main`.
2. Production `.env` from `.env.example`: live keys, `APP_ENV=production`, `APP_DEBUG=false`, new `APP_KEY`, real `APP_URL`, `CRON_TOKEN`, `SESSION_SECURE_COOKIE=true`, `FORCE_HTTPS=On`.
3. `composer install --no-dev --optimize-autoloader`; `php artisan storage:link`; `php artisan route:cache` and `view:cache` are fine, **not** `config:cache` (K9).
4. Install `deploy/root.htaccess` and check the blocked URLs return 403.
5. Delete from the server: `shop.sql`, `tmp_schema_probe.php`, `error_log`, `software-testing-report*.html`, `.env.live-backup`, `demo/db-backup/`, `updates/`.
6. Cron (server crontab), each with `?token=CRON_TOKEN`: `/cron/update-currencies`, `/cron/clear-carts`, `/send-cart-reminder-emails`.
7. Admin › Payment Methods: PayU sandbox **off**; only the gateways in use active.
8. Run the SQL files from §5, with a database backup first.
9. Smoke test: register (DigiLocker/GSTIN), OTP login, add to cart, PayU payment, invoice PDF, courier quote.

---

# Round 2 (2026-12-03, branch `sabir/go-live-round2`)

## 7. Fixed in round 2

| # | Problem | Status |
|---|---|---|
| R1 | **Vendor backdoors.** `/translation-check/{x}` (and Stripe/Iyzico/nGenius helpers) signed the visitor in as the first admin when `activation.activeitzone.com` answered "bad". `/compare/details/{x}` dropped add-on tables for anyone. The Voguepay callback dumped the DB and **dropped every table** on a "bad" answer (URL hidden in base64). The exception handler routed `/customer-products/admin` errors into one of these. | ✅ All removed |
| R2 | **OTP was always `123456`** and never sent: OTP login, registration (phone + email), phone change. Anyone knowing a phone number could sign in as that customer. | ✅ Random codes sent by SMS (admin OTP configuration, DLT template `phone_number_verification`) / email. Staging: `OTP_TEST_CODE`, ignored in production. Staff can't use OTP login through `/login-via-otp`; the `/send-otp` → `validate-otp-code` flow still lets them (round 3, P5) |
| R3 | `/email-change/callback?new_email_verificiation_code=&email=x` matched every user with no code (924 locally; the first is staff), changed their email and signed in as them. | ✅ Empty/short codes refused |
| R4 | Password reset (email and phone): no code / empty code matched users with a NULL code; codes never expired and were never cleared; registration set `123456`. | ✅ `PasswordResetCode`: 6 digits, 30 min, one use, 5 tries |
| R5 | Courier shipping charge was whatever the browser posted (0 or negative). | ✅ Charged from the quote `/shipment/rates` gave this session |
| R6 | Storefront checkout accepted staff-only fields (invoice discounts/adjustments, staff names, PO/LR, order date, code prefix). | ✅ Dropped unless the order comes from Add Order |
| R7 | PayU: a valid success callback could be replayed; each replay credited the wallet again. Webhook stored any post. | ✅ One use per PayU payment id; webhook keeps only hash-valid posts |
| R8 | Order re-payment, refund request, refund reason: any order / order line by id. Refund money would go to the requester. | ⚠️ Re-payment only. `RefundRequestController` (`request_store`, `refund_request_send_page`, `reason_view`) was **not** changed and still takes any id; see round 3, open item P2 |
| R9 | Order tracking showed any order (name, address, items) by sequential code. | ✅ Signed in: own orders; guest: order code + email/phone on the order; rate-limited |
| R10 | Order details / re-order, addresses (customer + seller), cart lines, support-ticket reply/view, messages, conversations, document requests, customer listings, wishlist, notifications: any record by id. | ✅ Owner only (staff where they need it) |
| R11 | Uploads: any signed-in user could download/preview/delete any file. | ✅ Owner or admin/staff |
| R12 | KYC documents (Aadhaar, PAN, GST, licences) saved public as `time()_originalName` with the client's extension. | ✅ New files: 40 random chars + safe extension. ⏳ Existing files keep guessable names (see 8) |
| R13 | Gateway chosen from a posted `payment_option` (checkout, re-payment, wallet, packages, credit) could start any gateway. | ✅ Only `PAYMENT_GATEWAYS` (+ wallet/COD where they make sense) |
| R14 | No rate limits on OTP send/verify, GST/IFSC/KYC lookups, registration. | ✅ `otp-send`, `otp-verify`, `paid-lookup`, `registration` limiters; `TRUSTED_PROXIES` so limits see visitor IPs |
| R15 | Mobile app API (`/api/v2`): password reset brute-force, social login takeover, file overwrite/delete via `filename=../../.env`, any customer token could use seller endpoints (mark orders paid, edit any product/coupon), free wallet orders, invoices/carts/addresses of anyone. No sign the app is used. | ✅ API off unless `MOBILE_API_ENABLED=true`. ⏳ Fix before switching on (list in the round-2 API audit) |

## 8. Still open after round 2

| # | What | Who |
|---|---|---|
| O1 | **Vendor phone-home** in `vendor/aiz-packages/color-code-converter`: ~1 in 10 page renders sends the domain and the whole `addons` table (purchase codes) to activeitzone.com, with blocking curl and no timeout. Licence telemetry; removing it is a licence decision. It lives in `vendor/` (reinstalled by composer), so a fix means forking/replacing the package. | 👤 Decide |
| O2 | Existing KYC files in `public/uploads/document/` keep guessable names. Rename them with random names and update the user columns (SQL), or move to private storage served by an admin-only route. | ⏳ |
| O3 | `composer.lock`: Composer refuses to resolve because installed `laravel/framework` 10.48.22 and `setasign/fpdi` 2.5 have published security advisories. Upgrade to the latest 10.x / fpdi 2.6.x, test, then commit the lock. | ⏳ |
| O4 | C4 (dead add-on routes): not done; views reference ~40 of their route names, removing them could break pages. Harmless once `APP_DEBUG=false`. | Won't do now |
| O5 | Profile: password change without the current password; `new-user-email` marks the email verified without checking it. Reviews: rating not capped, no purchase required. | ⏳ |
| O6 | SMS template `phone_number_verification` must exist with a DLT-approved body containing `[[code]]`, and an OTP provider must be active in Admin › OTP Configuration, or OTP login/registration will say "could not send". | 👤 Check before go-live |

---

# Round 3 (2026-12-04, branch `sabir/go-live-round3`)

Full review: `REVIEW_2026-12-04.md` (not committed; local file). This round fixes its critical items.

## 9. Fixed in round 3

| # | Problem | Status |
|---|---|---|
| T1 | **No account → admin.** `POST /shops` created and signed in a seller even with the vendor system off; `POST /seller/profile/update/{id}` set the password of any user id, the admin's included. | ✅ Sign-up 404 unless `vendor_system_activation` is on; seller profile updates the signed-in seller only. Admin-side `ProfileController::update` had the same hole (any staff → owner's email/password): own profile only |
| T2 | **SQL injection in live search** (`POST /ajax-search`, public): the search text was pasted into `orderByRaw`. Same code in `SearchController` and the app API. | ✅ Bound parameters |
| T3 | **Stored XSS into the staff panel**: contact form (public) and support tickets/replies were printed raw to staff and in the staff emails. | ✅ Contact text escaped (screen + mail); ticket HTML through `safe_rich_text()` (editor tags only, no attributes) |
| T4 | **Any staff → Super Admin.** Permission checks were only on the form pages, not on `StaffController::store`, `RoleController::store/update/add_permission`. `admin` middleware lets every staff user in. | ✅ Save handlers need the same permission as their page. Only the owner / Super Admin may hand out Super Admin, edit a Super Admin's account, or grant a permission they don't hold; nobody else may edit their own role |
| T5 | **Any staff → code on the server**: addon install, `/update`, app-translation import (stored the upload under `public/app-translations/` with a content-guessed extension, i.e. `.php`). | ✅ Addons and `/update` owner / Super Admin only (new `super_admin` middleware). Translation import reads the JSON in memory, stores nothing, needs `language_setup` |
| T6 | **Any staff → `.env`**: `env_key_update`, `payment_method_update`, OTP credentials wrote any key; a newline in a value added lines (`APP_DEBUG`, `PAYMENT_GATEWAYS`, `MOBILE_API_ENABLED` …). | ✅ `App\Support\EnvFile`: only keys the settings pages own, one line per value. `env_key_update` (SMTP, social login, file system, cache) owner / Super Admin only; the others need their page's permission |
| T7 | **Staff → owner via Customer edit** (`customers/update/{id}` took any user, then forgot-password). Also "log in as customer", ban, approval. | ✅ Customers only |
| T8 | **Seller panel on anyone's records**: coupons, products (update, publish, feature, SKU), orders (view, status, payment status, export). | ✅ Own records only |
| T9 | **Wallet refund on cancel** credited unpaid wallet orders and paid again on every repeated "cancelled" (admin, seller, service). | ✅ Paid wallet orders only, first cancel only |
| T10 | Staff dashboard widgets: `interval_type` pasted into SQL. | ✅ DAY/WEEK/MONTH/YEAR/all only |
| T11 | `deploy/root.htaccess` would 500 the whole site (unescaped spaces in a `RewriteRule`). | ✅ Fixed; checked with `httpd -t` (old: "bad flag delimiters", new: Syntax OK). Now also blocks scripts anywhere under `public/` (not just `public/uploads/`), `/deploy/`, `tmp_schema_probe.php`, the testing reports |

Note for staff roles: a staff member with only `smtp_settings` / `social_media_logins` / `file_system_&_cache_configuration` can still open those pages but can no longer save them (owner / Super Admin only), because the same handler writes every `.env` key.

## 10. Still open after round 3

| # | What | Severity |
|---|---|---|
| P1 | Deactivated staff (`staff.status = 0`) can still sign in and use the panel. | Medium |
| P2 | Refund requests on any order line (R8 gap above); no paid/delivered/window/duplicate checks. | ✅ Round 4 (U1) |
| P3 | PayU charges `grand_total` even when credit covers part; wallet payment has no lock (parallel double spend); unpaid "wallet" orders created when balance is short; COD accepted when off; re-payment of cancelled/paid orders. | ✅ Round 4 (U2–U5) |
| P4 | Courier quote not tied to pincode/cart; `setFodShipping` zeroes shipping; 422 on a missing quote is ignored by the checkout JS. | ✅ Round 4 (U6) |
| P5 | Staff OTP login via `/send-otp`; registration OTPs skip the `otp-send` limiter; OTP phone number format differs from other SMS (test with the live provider). | ✅ Round 4 (U7–U8); still send one real OTP before go-live |
| P6 | Batch Master COA/biowaste upload unvalidated, stored under `public/` (now blocked from running by the htaccess, still serves `.html`). Staff-side KYC uploads keep client names/extensions. | High |
| P7 | Second vendor phone-home: `AdminController:70`, `HomeController:825`, `ShopController:109`, `LanguageController:114`, `ProductService:172`, `auth/login.blade.php:8` mail the server name to the vendor every 30 days, and crash those pages if `public/assets` isn't writable. | 👤 Decide (with O1) |
| P8 | Scheduler: add `* * * * * php artisan schedule:run` to the server cron (credit reminders, courier tracking). | 🖥️ |
| P9 | Laravel 10.48.22 CVE-2024-52301 (`?--env=` with `register_argc_argv=On`) can switch off the production guards: upgrade (O3) or confirm `register_argc_argv=Off`. | High |
| P10 | 58 state-changing GET routes (`…/destroy/…`, bans, approvals) + `same_site => null` hard-coded; `LOG_LEVEL` ignored (hard-coded `debug`). | Medium |
| P11 | Other admin controllers still guard only their GET pages (the CMS pattern); round 3 covered the ones that lead to takeover. `OrderController::update_payment_status`, `update_delivery_status`, `bulk_order_status`, `orderBulkExport` are next. | Medium |

Tests: `tests/Unit/GoLiveRound3UnitTest.php` (passes, no DB), `tests/Feature/GoLiveRound3Test.php` (needs MySQL; not run yet, see the commit message).

---

# Round 4 (2026-12-04, branch `sabir/go-live-round4`, from `sabir/all-features`)

## 11. Fixed in round 4

| # | Problem | Status |
|---|---|---|
| U1 | **Refunds**: any customer could request a refund on any order line (money to the requester); no paid/delivered/refundable/window/duplicate checks; `refund_pay` could pay the same refund again; seller approve/reject and the reason pages took any refund; admin pay/reject/config had no permission check. | ✅ Own line only, same rule as the "Send" button (paid, delivered, refundable, within `refund_request_time` days, no request yet). Pay claims the row under a lock, once; needs `accept_refund_request` (reject: `reject_refund_request`). Sellers act on their own refunds only |
| U2 | **PayU charged `grand_total`** when credit already covered part (customer paid in full and still owed the credit). | ✅ PayU cart and re-payment charge `CreditUse::amountDueNow` (as Razorpay and the wallet already did) |
| U3 | **Wallet double spend**: balance read, then written, with no lock; two checkouts at once both paid from it. Short balance left an unpaid "wallet" order and a blank page. Offline wallet recharge approval credited again on every approve; top-up amount unchecked. | ✅ One conditional `UPDATE … WHERE balance >= amount`; short balance says so and leaves the order unpaid to pay another way. Approval only moves money on a real change, needs `view_all_offline_wallet_recharges`; top-up 1 … 1 crore |
| U4 | **Options that are off were accepted**: cash on delivery with COD off or for a product without COD; wallet with the wallet system off. | ✅ Refused before the order is created (same rule as the page) |
| U5 | **Re-payment** of paid, cancelled or fully-credit orders (₹0 wallet "payment" marked it paid and released the gift reward); a second success callback recorded twice. Razorpay re-payment sent `$order->amount` (no such field: ₹0) and cart payments were rounded to whole rupees. | ✅ Refused unless something is due; already-paid is a no-op; Razorpay charges the exact due amount in paise |
| U6 | **Courier charge** (R5 gap): the quote was kept per carrier only, so a customer could quote a near pincode, a small cart or a posted `package`, use the FOD button to zero shipping, or quote one service and post another. | ✅ Quotes remember the pincode and cart they were made for; `/shipment/rates` always weighs the real cart; at checkout the posted service's quote is put on the cart, and refused if the cart or delivery address changed. The checkout page now shows the message instead of spinning |
| U7 | **OTP**: staff and the owner could sign in by OTP through `/send-otp` → `validate-otp-code`; no per-number limit on wrong codes; post-login `redirect_url` could point to another site. | ✅ Customers and sellers only; 5 wrong codes per number void the code; redirect stays on this site |
| U8 | **OTP SMS**: registration's `verify-phone` / `verify-email` skipped the `otp-send` limiter; one number could be flooded from many IPs; OTPs went out as `9198…` while every other SMS sends `+9198…` (Fast2SMS expects that); a rejected SMS still said "OTP sent". | ✅ Registration OTP steps share the OTP limits, plus 5 per hour per destination; same number format as other SMS (Nexmo/Vonage gets digits only); a Vonage rejection or failed call is reported as not sent |

Tests: `tests/Feature/GoLiveRound4Test.php` (9 tests). Full suite: 194 tests, 0 failures, 1 skipped.

Not covered by tests (need real gateways): a live PayU and Razorpay payment with credit applied, a courier quote → order → AWB booking, and one real OTP SMS through the active provider (Nexmo). Do these on staging before go-live.


---

# Migrations (2026-12-04, branch `sabir/migrations-baseline`)

Before: 102 migration files, 37 recorded as run, 65 never run (their changes were applied with `sqlupdates/*.sql`), plus 4 package migrations pending. 121 of the 158 tables had no migration at all. 24 migrations changed data (seeds, backfills, product expiry dates rewritten to month end); 25 had no "already exists" check. Running `php artisan migrate` would have failed part-way and rewritten data.

Now:
- `2026_12_04_000000_baseline_schema` creates every table exactly as live (`database/baseline/2026_12_04_schema.sql`, `CREATE TABLE IF NOT EXISTS` only). Empty database: builds the full schema. Existing database: no-op. `down()` refuses.
- The 102 old files are in `database/migrations/archive/` (history, not loaded).
- Five no-op files with the names of the Sanctum, Socialiter and Payku package migrations stop those packages' own migrations from running.
- `tests/Unit/MigrationsAreSchemaOnlyTest`: any migration that writes rows or drops/truncates/renames anything fails the suite. Data changes stay in `sqlupdates/*.sql`.
- Checked on a throwaway database: baseline run twice, schema identical to live (2,649 tables/columns/indexes/foreign keys), 0 rows.

`migrate:status` on this database: 6 pending (baseline + 5 no-ops), all no-ops here. Running them only records them as run. The `migrations` table still has 37 rows for archived names (harmless).

**Server behind the baseline (2026-12-24):** on the AWS server `migrate` failed with "Unknown column 'amountwise_discount' in 'orders'". The baseline matches the local database, but that server never had some older `sqlupdates` files run (at least `order_invoice_adjustments.sql`), and the baseline only creates missing tables, not missing columns. Fix: `2026_12_04_000001_add_columns_missing_from_baseline` adds every column the baseline has and the database lacks (additive only, no rows touched, a different type is left alone), and the points migration no longer depends on another column's position. `php artisan schema:missing` lists the gap without changing anything. `tests/Feature/SchemaCatchUpTest` covers it. Run artisan on the server as the web user (`sudo -u www-data php artisan ...`): run as `ubuntu`, it could not write the log file.

**Cart columns on that server (2026-12-24):** `schema:missing` showed its `carts` amount columns were still 2-decimal (`cart_three_decimals.sql` never run). The new cart price check then saw a change on every look and sent customers back from checkout. Fixed in code (it compares what is actually stored) and by `2026_12_24_000003_cart_amounts_at_order_precision`, which widens the five columns. The other "different type" lines there (`json` here, `longtext` in the baseline) are the same thing under MySQL and MariaDB and need nothing.

**Data files (2026-12-24):** `php artisan sqlupdates:run` runs the files named in `sqlupdates/run_list.txt`, top to bottom, once each, and records them in `sql_update_runs` (created by a migration). Only listed files ever run; a listed file must change rows only and be safe to run twice. A statement failing anywhere in a file stops the run and that file is not recorded. `--pretend` lists what would run; without `--force` it asks first. `tests/Feature/SqlUpdatesRunnerTest` covers it. Migrations stay structure only.

Destructive Artisan commands are blocked (branch `sabir/block-destructive-commands`): `migrate:fresh`, `migrate:refresh`, `migrate:reset` and `db:wipe` are replaced by app commands of the same name (`app/Console/Commands/Protect/`) that print an error and exit 1, whatever options are passed. Laravel 10 has no built-in switch for this. Tested against a throwaway database (a row survived all four); `tests/Feature/DestructiveCommandsAreBlockedTest` keeps it that way. `migrate` and `migrate:rollback` still work (rollback of the baseline is refused by the baseline itself).
