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

- SQL files to run, in order: round 1–3 cleanup files (`master_category_brand_cleanup.sql`, `customer_transport_cleanup.sql`, `attribute_sizechart_cleanup.sql`), `sqlupdates/cart_three_decimals.sql`, then any `sqlupdates/v*.sql` newer than the live database.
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
