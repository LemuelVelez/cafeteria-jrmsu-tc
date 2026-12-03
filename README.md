# JRMSU-TC Cafeteria

Responsive food ordering, point-of-sale, delivery, inventory, promotion, notification, and reporting system for JRMSU-TC, Tampilisan.

## Stack

PHP 8.2+, CodeIgniter 4.7, MySQL 8/MySQLi, Bootstrap 5.3, vanilla JavaScript, and the Node.js 18+ development gateway. New browser libraries are stored locally under `public/assets/vendor/` so barcode, QR, and report functions work on a local network without runtime CDN dependencies.

## Setup

```bash
chmod +x cafe
./cafe setup
```

Create the MySQL database, update `MySQL_Database_URL` and `encryption.key` in `.env`, then run either the Spark commands directly or the `cafe` aliases:

```bash
php spark migrate
php spark seed

# equivalent aliases
cafe db migrate
cafe db seed
```

`php spark migrate` is project-wrapped to run CodeIgniter migrations with `--all`; migrations already present in CodeIgniter's migration history are shown as **SKIPPED**, and only pending migrations are applied. `php spark seed` first verifies migrations, then checks the `seeder_runs` registry. Already-recorded seeders are **SKIPPED**; on an upgraded database, existing seed data is detected once and adopted into the registry without rerunning that seeder. Only pending seeders execute. Both commands use colored/emoji progress. Normal `php spark seed` verifies seven required seeders and automatically imports only individually kitchen-approved demo recipes. Unapproved recipes are optional for application setup, are never recorded as seeded, and no longer generate ten misleading deferred seeder rows. The historical `IngredientSeeder`/`RecipeSeeder` markers are preserved but neither bulk seeder is replayed. `php spark seed strict` requires all eight kitchen-approved, sourced demo recipes and verifies their stored data before reporting acceptance.

For a complete demo reset:

```bash
cafe db refresh
```

Run the development stack with:

```bash
cafe run dev
```

The backend starts on `http://127.0.0.1:8080` and the frontend gateway on `http://127.0.0.1:5173` by default.

## Commands

```text
cafe setup
cafe run dev
cafe run backend
cafe run frontend
php spark migrate
php spark seed
php spark seed strict
php spark populate
php spark populate guided hot-americano
cafe db migrate
cafe db seed
cafe db refresh
cafe db backup
php spark cafe:clean [--keep=emails] [--before=YYYY-MM-DD] [--include-cash-records] [--yes]
cafe db clean
cafe db restore writable/backups/<verified-file>.sql.gz
cafe db restore-check
cafe test
cafe lint
php spark inventory:reconcile
cafe install-command
cafe help
```

For presentation cleanup, run `php spark migrate` and then `php spark cafe:clean` (or `cafe db clean`) in a quiet maintenance window with ordering and dispatch jobs stopped. The command requires typing `CLEAN` unless `--yes` is supplied and creates a database backup first. It removes order, payment, review, promotion-usage, notification, SMS/push delivery and queue history, and removes non-protected accounts (or deactivates accounts referenced by staff records). All administrators, the seeded `admin@jrmsu.edu.ph`, `cashier@jrmsu.edu.ph`, `rider@jrmsu.edu.ph`, `customer@jrmsu.edu.ph` accounts, and `--keep` email addresses are preserved. `--before=YYYY-MM-DD` limits only account selection, not transaction-history removal. The optional `--include-cash-records` also removes cash-count revisions, cash counts, daily inventory checks and on-call work entries; these records are otherwise retained.

Cleanup keeps `products` and `ingredients` (including both stock balances), `categories`, `product_addons`, `product_allergens`, `allergens`, `product_recipes`, `ingredient_cost_history`, `promos` (only `used_count` is reset), `settings`, `seeder_runs`, `migrations`, `nutrition_search_cache`, `demo_nutrition_resets`, `audit_logs`, `inventory_movements`, `ingredient_movements`, `attendance_pay_rates`, `attendance_shifts` and `attendance_punches`. Ledger order references are detached and existing foreign keys may clear references to deleted users; stock and ledger quantities are never changed. Because historical sale movements remain while orders are removed, the existing `inventory:reconcile` order-reservation comparison can report a mismatch even when stock balances match the ledgers. Restore the database using `cafe db restore writable/backups/<file>` with the printed backup filename. The database backup does not contain uploaded avatar files; deleted account avatars are removed after the database commit.

## Fulfillment, payment, and order statuses

| Order type | Enforced payment mode | Workflow |
|---|---|---|
| Pickup | Cash on Pickup | Pending → Confirmed → Preparing → Ready for Pickup → Completed |
| Delivery | Cash on Delivery | Pending → Confirmed → Preparing → Ready for Delivery → Out for Delivery → Delivered |

Cancellation is allowed from Pending, Confirmed, Preparing, Ready for Pickup, or Ready for Delivery. Payment is marked `paid` when pickup reaches `completed` or delivery reaches `delivered`; cancellation marks the payment failed where applicable. Prices, add-ons, promotions, stock, totals, and allowed transitions are always recalculated or validated on the server.

## Inventory

`InventoryService` is the only application service that changes `products.stock`. Every opening quantity, stock-in, sale, cancellation restock, adjustment, and waste transaction writes an `inventory_movements` ledger row. Product editing cannot overwrite current stock. Admins manage stock through **Inventory**; cashiers have a read-only inventory view. Run `php spark inventory:reconcile` to compare current stock with the ledger and quantities reserved by non-cancelled orders.

The default delivery fee is `40.00`. Precedence is: the `CAFETERIA_DELIVERY_FEE` environment value, then the `Config\Cafeteria` fallback of `40.00`; the settings seeder also initializes the stored delivery fee to `40.00` for a fresh database.

## Barcode and QR workflows

Products can have unique SKU and barcode values. Cashiers can keep the POS scan field focused and scan USB/Bluetooth barcodes to add products. Admin inventory stock-in/adjustment/waste forms can select a product by scanning. Printable labels include product name, price, barcode, and a QR code linking to the public product-information page.

Customer order details contain an HMAC-signed verification QR. Staff scans open `/staff/orders/verify/{token}`; sequential order IDs alone are not accepted and tampered signatures are rejected. Riders can also scan the verification QR before hand-off.

## Nutrition and customer history

Products support serving size, calories, protein, carbohydrates, fat, sugar, fiber, sodium, allergens, and an optional healthy-choice tag. Customers can filter menu items under 500 kcal or exclude a selected allergen and can see nutrition details before ordering.

Customer order history supports keyword, status, type, and date filters with pagination. It includes order totals, payment information, status timeline, signed QR, delivery details, and reorder. Reorder rechecks current product availability, prices, add-ons, and stock and reports skipped items.

## Notifications and reports

All roles receive in-app notifications through the notification bell. Order, assignment, cancellation, and inventory alerts are written transactionally with the related business operation. Customer status notifications poll while the page is visible; selected order statuses can also be emailed when `email_order_notifications` is enabled.

Admin reports include paid-only sales, orders, inventory movements, popular/slow food items and add-ons, and delivery transactions. Reports support date ranges, CSV export, print, and local charts. Paid sales are recognized only when `payment_status = 'paid'`.

## Seeded accounts

All starter accounts use `Cafeteria#2026Demo`. Change this immediately outside local development.

| Role | Email |
|---|---|
| Admin | `admin@jrmsu.edu.ph` |
| Cashier | `cashier@jrmsu.edu.ph` |
| Rider | `rider@jrmsu.edu.ph` |
| Customer | `customer@jrmsu.edu.ph` |

## Security

Passwords require at least 10 characters with uppercase, lowercase, number, and symbol characters; common passwords and passwords containing the user's name/email username are rejected. Five consecutive failed logins lock the account for 15 minutes. Login responses stay generic.

Authenticated sessions include an account `session_version` and idle timeout. Admin/cashier/rider default to 30 minutes and customer to two hours. Password, role, and account-state changes invalidate old authenticated sessions. Rider customer phone/address data is visible only while a delivery is Ready for Delivery or Out for Delivery; completed/cancelled details are masked. Admin PII reveals and other sensitive actions are written to `audit_logs`.

Production security is environment-driven. Recommended production values are:

```dotenv
CI_ENVIRONMENT = production
app.forceGlobalSecureRequests = true
app.cookieSecure = true
app.CSPEnabled = true
CAFETERIA_IDLE_TIMEOUT = 1800
CAFETERIA_IDLE_TIMEOUT_ADMIN = 1800
CAFETERIA_IDLE_TIMEOUT_CASHIER = 1800
CAFETERIA_IDLE_TIMEOUT_RIDER = 1800
CAFETERIA_IDLE_TIMEOUT_CUSTOMER = 7200
CAFETERIA_DELIVERY_FEE = 40.00
```

Keep the web root pointed to `public/`, use HTTPS, replace demo credentials, and keep `.env` outside version control. On the **deployed server**, set `CI_ENVIRONMENT = production` in the active `.env` (the example file is for local development) and restart PHP/the web server; otherwise CodeIgniter may show detailed exception pages. The debug toolbar is disabled for the application's strict CSP, including during local development.

Backup troubleshooting: Admin → Backups works without `mysqldump` by using the bundled PHP table exporter, but this fallback does not include stored procedures or triggers. Ensure PHP `zlib` and MySQL connectivity are enabled and the PHP/web-server user can write to `writable/backups/`. Check `writable/logs/` for details on errors and verify/restore a newly created archive on a separate database before relying on it.


## Panel correction upgrade (migrations 000023–000033)

On an existing installation, **back up the database** and configure a sufficiently strong `encryption.key` before migrating. New reversible migrations add delivery fulfillment, `max_stock` and stock-out, ingredients/recipes/cost snapshots and preparation checks, encrypted PII/optional TOTP, attendance tables, order issues/preferences, ingredient stock ledgers, cached nutrition lookup, and optional Web Push subscriptions/outbox with per-device delivery receipts and liquid ingredient density. Do not edit already-applied migrations.

- Admin → **Inventory**: scan by USB or phone camera (native detection or offline Code 128B/EAN fallback), move stock in/out, record waste, reconcile a repeated-scan physical count session, and inspect stock cards. Only `InventoryService` mutates stock. Low-stock notifications are threshold-crossing events (administrators and cashiers). Stock is reserved when the order is placed—not when cash is received.
- Admin → **Costing**: ingredient purchase units/cost history, recipes, density-aware liquid quantities, cost and gross margin, calculated nutrition per serving, manual verification, and an optional cached server-side USDA lookup using the public demo access. Ingredient stock can be received and recipe stock reservations enabled in Admin Settings after initial stock counts. Product nutrition is set back to *Estimated* on ingredient/recipe changes. Seeded manual values are not independently laboratory-verified.
- **Menu** at `/menu` is publicly accessible. Admin → Settings → Printable poster opens A4/A6 QR poster. Receipts show QR and a 4-digit pickup code. Staff mark all lines prepared before **Ready for Pickup**, and verify an order QR/code before hand-off.
- Admin → **Reports**: sales, orders, inventory, popular/slow products, deliveries, profit (historical item cost snapshots), low stock, and audit. Print from the browser or choose **Print → Save as PDF**; the application does not bundle a server-side PDF library.
- Account Settings: enrollment in local RFC 6238 TOTP, notification email preferences, log out other sessions, customer data export and deletion request. Admin Settings can require admin TOTP. Approve customer deletion at `/admin/privacy/deletion-requests` (financial orders retained and contact data anonymized).
- `php spark db:backup` and `cafe db backup` create checksum-protected gzip backups under `writable/backups/`; `php spark db:restore FILENAME` and `cafe db restore FILENAME` verify checksum, require confirmation, and create a pre-restore backup. Never serve this directory publicly. Run `cafe db restore-check` (or `php spark db:restore-check`) during a quiet maintenance window to create a new verified backup, restore it into **only** the absent `<database>_restore_check` schema, compare key table counts, and automatically remove the scratch schema. The command refuses an existing scratch schema and requires the `mysql` client plus MySQL CREATE/DROP DATABASE privileges; it does not overwrite the original database. Backup retention chooses distinct daily, weekly and monthly snapshots.
- Staff attendance exists at `/attendance` and is **disabled** unless Admin → Settings enables `attendance_enabled` after panel approval. Admin `/admin/attendance` manages shifts/rates and print/CSV estimated wages; Admin → Reports also has a gated attendance tab. Overtime and night premiums are editable database settings, not imposed legal constants. Shift edits validate real 24-hour times and grace periods, same-day rate edits do not duplicate entries, and wage CSVs neutralize spreadsheet formulas.

**Operational verification:** Install Composer dependencies and configure MySQL before running `cafe db refresh`, `cafe test`, `cafe lint`, `npm run check`, and `php spark inventory:reconcile`; then test migration rollback/reapply and a restore drill against a disposable database. This archive was prepared without Composer vendor packages or a running MySQL server, so full database integration tests, fresh-seed success and rollback could not be executed here. Do not deploy to production without those checks.

**New integration tools without additional environment keys:** `npm run check` now executes an offline decoder test for valid/invalid Code 128 B and UPC-A. Admin → Costing → USDA nutrition search can import FoodData Central data, caching responses for offline revisits; it uses USDA's publicly documented test access and may be subject to rate limits, not a private API key. Admin → Settings controls ingredient-stock tracking (off until stocked), Web Push (off until HTTPS and browser approval), backup retention, low-stock digest, and notification-retention settings. VAPID keys are generated locally and kept encrypted in database settings with the existing `encryption.key`; they are never placed in `.env`. Backups reuse the original `AWS_REGION` and `AWS_S3_BUCKET` configuration if S3 is enabled.

**New maintenance commands:** `php spark inventory:low-stock-digest` (requires configured mail transport and enabled setting), `php spark notifications:prune` (removes old *read* notifications), `php spark notifications:push` (flushes opt-in Web Push outbox), and `php spark notifications:sms` (order SMS, disabled by default). Schedule the active commands with cron/Windows Task Scheduler in addition to `php spark db:backup` and `php spark inventory:reconcile`. A sample Linux schedule is: daily `0 7 * * *` for low-stock digest, daily `20 2 * * *` for pruning, and each minute `* * * * *` for push outbox. On Windows use the project directory as working directory and `php.exe spark <command>` as task action. Order SMS is sent only through SMS API PH. Set `SMS_ENABLED=1` and `SMSAPIPH_API_KEY` in `.env`, turn on "Order SMS" in Admin → Settings, and schedule `* * * * * php spark notifications:sms` (Windows Task Scheduler: every minute). SMS API PH limits sending to 1 SMS per 10 seconds per API key; CLI dispatch spaces send attempts by 10 seconds and rate-limited messages remain queued for retry. See `.env.example`.

**Remaining limitations:** Source-verified PhilFCT ingredient seeding is not included (USDA lookup provides imported, cited alternatives). The offline camera fallback supports **Code 128 B and EAN/UPC**, not all QR/barcode symbologies in older browsers; a native `BarcodeDetector` can scan additional formats. Server-side PDF generation is not installed; use browser Print → Save as PDF. Optional Web Push delivery, SMTP, ingredient oversell isolation under load, full permission and migration rollback checks, and a complete MySQL backup/restore drill require testing with a running database and browser/server infrastructure before production. Some legacy CRUD actions have not been fully integration-verified for audit diff coverage.

**Retry and unit safeguards:** Web Push dispatch takes a MySQL advisory lock and records successful delivery separately for each subscribed device; a partial failure retries only unsuccessful devices. Ingredient volume units (mL/L) cannot be treated as grams without their editable density in g/mL, while piece and mass units stay separate. Re-run new migration `000032` (delivery receipts) and `000033` (liquid density) on the target database before enabling Web Push or recalculating recipes.

### Panel corrections: source-led nutrition and acceptance (2026-10-19)

The ingredient and recipe seeders are registered in `DatabaseSeeder` and accept explicitly sourced CSVs under `app/Database/Seeds/data/`. Their distribution contains **headers only**: the project does not ship invented nutrient figures or pretend that PhilFCT food IDs were checked. Fill `ingredients.csv` with adviser-reviewed PhilFCT food IDs or USDA FDC data obtained from the actual nutrition service, plus measured conversions; then fill `recipes.csv` with the quantities and serving details for all demo products **before the first seed**. Already-recorded seeders are not replayed on upgraded databases: deploy corrective data migrations or use the admin interfaces instead. Ingredient opening stock is ledger-backed; nutrition verification remains a human approval. Fresh demo products have no numeric nutrition values until an actual recipe/source is supplied.

Report page numbering using `@page` margin boxes requires Chromium/Chrome **131 or newer** and enabling the browser's print headers/margins as appropriate. MySQL-backed and device acceptance status is tracked in `docs/acceptance/PANEL_CORRECTIONS_REPORT.md`; the presence of code is not proof of a verified correction.

### Delivery confirmation / API privacy (panel correction continuation)

Customer order pages render a *delivery-only QR* while a delivery is out for delivery; the rider may scan that QR or use the customer-provided four-digit delivery code. The kitchen-ticket QR is not valid delivery evidence. The delivery-only QR expires as soon as the status changes, and the signed token is never returned from the order API. Order API responses whitelist public fields and hide customer contact from riders after completion. Rider ticket and QR verification pages enforce assigned-rider access.

Stock threshold alerts are once per crossing from above to at/below the reorder level, not repeated at zero; restock above the limit re-arms them. Database and device acceptance checks remain outstanding.

### Customer data privacy exports and deletion

Authenticated customers can download their own data via **Settings → Export data**. The JSON includes only whitelisted profile fields, order history, order items, payments (without merchant transaction references), and reviews. Internal token/code hashes, audit records, delivery verification evidence, and cost snapshots are never exported. Exports are audited and use no-store HTTP headers.

When an admin approves a customer deletion request, a single transaction anonymizes account details, clears optional order/line-item/status/issue notes and review comments, removes push subscriptions, notifications and login/reset tokens, and invalidates old sessions. Historical financial orders and payments remain for reconciliation. Stored avatar media is deleted after the database commit. The relevant tests are `tests/Unit/CustomerPrivacyProjectionTest.php` and `tests/Database/CustomerPrivacyDatabaseTest.php` (requires the configured isolated MySQL test database).


### Signed order QR verification (October 2026)

Kitchen/dispatch (`o2`) and customer delivery (`d2`) QR tokens now use distinct,
HMAC-authenticated scopes, with their issue timestamp signed and a fixed **48-hour**
validity period. A 60-second clock-skew allowance applies; delivery QR is additionally
restricted to orders currently **Out for Delivery**. Verification fails closed when
`encryption.key` is absent. Legacy unsigned-timestamp QR tokens are not accepted:
**reprint older kitchen tickets and customer receipts** if they need verification.
The stable four-digit pickup and delivery confirmation codes remain available under
existing order-stage and rate-limit rules. Printed/digital code scans require real-device
acceptance testing.

The inventory stock card uses 25 rows/page and preserves ledger, date and movement
type filters. Report CSV files include order, profit and delivery summary metrics to
reconcile with on-screen totals. All database-backed acceptance and browser print
verification remain pending on a MySQL-enabled environment.


### Full-range stock card printing and audit privacy (continuation v7)

Admin and cashier stock cards remain read-only for the cashier, with 25 rows per
browser page. **Print full stock card** opens a separate print-ready page that
iterates every movement within the selected ledger/date/type filters, rather
than printing the current 25-row page. CSV download uses the same full-range
iterator and includes opening and closing balances, generated-by metadata,
movement counts and spreadsheet-formula-safe cells. Pagination retains stock
card filters. Chrome/Chromium 131+ is needed to print page numbers from
`reports-print.css`.

Account profile and avatar-removal changes now commit **together with their
single audit entry**. Existing avatar media is deleted only after commit;
failed transactions roll back and newly uploaded images are cleaned up. Audit
diffs redact customer names, addresses and unstructured free-text (including
notes, descriptions and reasons). When a sensitive field alone changes, the
audit records the changed *field name* but never its value. Audit insert errors
now fail the transaction instead of being ignored.

`StockCardExportDatabaseTest` and `AuditPrivacyTest` add regression coverage.
PHP syntax and JavaScript checks pass locally; Composer, PHP MySQLi and a real
MySQL database are still required to execute the MySQL-based acceptance tests
and manually verify printed page numbering.

### Push delivery and JSON API rejection hardening (continuation v8)

Web Push dispatch keeps per-device receipts and removes providers reporting HTTP
404 or 410. Push endpoint URLs are checked both at subscription time and before
sending, protecting against stored unsafe destinations. Dispatch state and a
scrubbed audit event commit in one transaction after sending. A mock transport
is provided for database acceptance tests without making external network calls.
`AuthFilter`, `RoleFilter`, and `ActiveAccountFilter` respond with JSON 401/403
for `/api/...` paths, including when requests lack AJAX headers.
`npm run check` and `./cafe lint` pass; MySQL-backed tests remain pending.

### Nutrition catalog readiness and seeder integrity

Run `php spark nutrition:catalog-audit` to validate coverage of all eight demo recipes and sourced ingredient names, measurement conversions, and batch settings before seeding. This command **does not fabricate or certify nutrition data**: the team must cross-check the named PhilFCT/USDA records, measured weights, supplier receipts, and human verification. The distributed `ingredients.csv` and `recipes.csv` intentionally have headers only, pending real source material.

`php spark seed` completes required demo data and imports each genuinely approved demo recipe independently. Missing recipe approvals are **optional, not seeded**; the command reports the number eligible (currently 0/8), not a false nutrition-success status. Neither obsolete bulk seeder is replayed; historical `seeder_runs` markers remain untouched. `php spark seed strict` fails until all eight measured, sourced, kitchen-signed recipes can be verified against MySQL. For older installations with previously recorded recipe seeder markers, reconcile changed approved data with an audited, append-only migration rather than deleting markers or replaying a seeder.

Authentication verification-email and password-reset resends atomically invalidate earlier tokens and write a `token_issue` audit event that records only the token purpose, not the token or account contact information. Notification-read acknowledgments are committed atomically and intentionally do not create an audit event.

### Supply optional approved nutrition recipes

The nutrition source CSVs currently contain only column headers. Normal `php spark seed` completes the application setup without executing unsigned optional recipe seeders; it does **not** mark any missing recipe as sourced or verified. Run `php spark nutrition:catalog-audit` for the detailed eight-product missing-ingredient and measurement checklist. Do not forge historical `seeder_runs` markers.

With MySQL available for the existing USDA response cache, the following commands allow importing **actual Foundation or SR Legacy FoodData Central nutrient records** while explicitly requiring measured conversion and business inputs. The commands accept shell positional arguments; quote ingredient names containing spaces.

```sh
php spark nutrition:ingredient-import <FDC_ID> "<INGREDIENT_NAME>" <PURCHASE_UNIT> <COST_PER_UNIT> <MEASURED_DENSITY_G_PER_ML_OR_DASH> <MEASURED_GRAMS_PER_PIECE_OR_DASH> <REORDER_LEVEL> <OPENING_STOCK>
php spark nutrition:recipe-add <PRODUCT_SLUG> "<INGREDIENT_NAME>" <MEASURED_QUANTITY> <RECIPE_UNIT> <WASTAGE_PERCENT> <RECIPE_SERVINGS> <COOKING_YIELD> <PACKAGING_COST>
php spark nutrition:catalog-audit
php spark seed
```

Use `-` for density when the ingredient is bought by mass/pieces and recipes use only mass/pieces; the CSV stores `0` as **not measured**, never as an estimated density. Volume-purchased products with per-100g nutrition and any volume-based recipe require a measured density. Use `-` for grams-per-piece only when pieces are not used. Never invent conversion values. USDA data is labelled `USDA FDC #… (Foundation/SR Legacy)` and is not misrepresented as PhilFCT. Incomplete nutrient records, repeat ingredients, unsupported data types, and duplicate or inconsistent recipes are rejected without truncating the existing CSV. A valid FDC food ID does **not** establish that the selected food matches your actual cooked ingredient; the team must confirm the match and receipts. The public USDA `DEMO_KEY` has network/rate limits. Products remain *Estimated* until human nutrition verification. **Each of the eight independent demo product recipes is imported only after its own source and kitchen worksheet pass validation.** The original bulk ingredient/recipe seeders are never replayed and their one-time tracking markers are preserved. For corrections to previously seeded recipes, use an audited append-only migration or authorized administrative entry, not registry deletion or seeder replay.

### Nutrition verification integrity

Admin product edits and API product updates use `NutritionEditPolicy`: changing price, availability, or numerically equivalent nutrition formatting preserves sign-off, but changing manual nutrition resets the status to **Estimated** and clears the verifier. Products with recipe lines cannot have per-serving nutrients overwritten directly; change the ingredient or recipe in **Admin → Costing** instead. Verification recalculates the recipe immediately before a human signs off. Manual ingredient editing requires explicitly entered source-backed nutrients (including actual zero values, not empty defaults), a PhilFCT/USDA reference, and measured density when volume-to-weight conversion is necessary. The eight demo recipes remain blocked without real source inputs.

### Eight-product nutrition source review (pending kitchen measurements)

See [`docs/nutrition/EIGHT_PRODUCT_SOURCE_STATUS.md`](docs/nutrition/EIGHT_PRODUCT_SOURCE_STATUS.md). The offline USDA SR Legacy candidate library and eight-product measurement workbook live under `app/Database/Seeds/data/`. Run `php spark nutrition:references` to audit the reference worksheet. These files do not seed demo nutrition, change products, or replace actual recipe measurements. Nutritional verification stays pending until sourced ingredients and kitchen-approved recipe quantities have been entered.


### Eight independent kitchen-approved nutrition seeders

Eight new registry-tracked classes run independently, in order: `ChickenAdoboRiceSeeder`, `PorkSisigRiceSeeder`, `FriedChickenMealSeeder`, `CheeseBurgerSeeder`, `CrispyFriesSeeder`, `IcedSpanishLatteSeeder`, `HotAmericanoSeeder`, and `CalamansiJuiceSeeder`. Use `php spark seed` to apply each **ready** seeder; it registers and runs only products with matching sourced entries in `ingredients.csv`, recipe quantities in `recipes.csv`, and an individually signed measurement worksheet. An unfinished product is excluded from the default seeding selection and **not recorded as complete**. The legacy `IngredientSeeder` and `RecipeSeeder` remain known to the registry for history but are never replayed. `php spark seed strict` continues to fail until all eight approved recipes are present and match the stored data.

Every new seeder imports only the missing ingredients required for its one product, records ingredient opening stock through `IngredientInventoryService`, and writes the recipe, cost refresh and audit records in one database transaction. An existing recipe is never overwritten. Re-running a satisfied seeder inserts nothing. Actual product nutrition remains **estimated** until authorized human verification. The included worksheet lacks approved recipe quantities: none of the eight optional recipe seeders can run yet, and no nutrition values have been invented. For corrections to data that was **previously seeded**, use a new append-only reversible migration rather than deleting or replaying old `seeder_runs` entries.

### One-command demo setup (`php spark populate`)

Run `php spark populate` to apply all available demo data **without answering
questions**. This invokes the existing migration-aware, registry-tracked seeder:
on a fresh database it populates demo users, categories, the eight menu products,
ledgered opening stock, add-ons, settings, promotion, and notifications. It is
safe to rerun because registered seeders skip existing data without overwriting
administrator entries. It checks the core `seeder_runs` records and verifies that all eight menu products exist. It does not recheck mutable demo fixtures (such as one-time welcome notifications), which may legitimately change after initial seeding.

**Nutrition remains separate:** no command can derive actual cafeteria recipe
amounts, packaging costs, kitchen approval, or food composition from the menu
names. Missing nutrition recipes remain unseeded and unverified; the default
command does not edit `ingredients.csv`, `recipes.csv`, or
`recipe_measurement_workbook.csv`. This is a complete *core demo setup*, not
full nutrition acceptance.

To optionally enter genuine measured recipes, use `php spark populate guided`
(or `php spark populate guided hot-americano` for one product). This is the
previous interactive workflow and updates the three CSVs only after the
operator supplies and confirms every required value and USDA source. The
legacy form `php spark populate hot-americano` also starts guided mode.
`php spark seed strict` still fails until full nutrition acceptance is possible.


## Queue display

Open `/queue-board` on the cafeteria TV or monitor (this public board shows today's pickup queue only). Tap **Enable sound** once to let the browser play the chime and voice announcements, then press **F11** for full-screen kiosk viewing (or use the board's Fullscreen button). Keep the tab visible for automatic four-second updates. Cashiers and administrators can press **Call again** on a ready pickup order, no more than once per 15 seconds. Admins can configure the queue display, sound, voice, number prefix, and ready-order expiry in **Settings**. Queue numbers reset to 001 each day (Asia/Manila); historical orders display their original order number. The feed never publishes customer details.

Menu photos use credited Unsplash and Pexels URLs. When offline, images automatically attempt their category placeholder and then the local cafeteria logo. Administrators may upload a file or paste a permitted HTTPS image URL in the Products editor.

## Panel forms (counter inventory, cash count and on-call staff)

After applying migrations `000042`–`000046` with `php spark migrate`, administrators can open **Reports → Daily counter inventory**. Choose the business date in **From**; this report is a *one-day* snapshot (Asia/Manila). The screen and printable university-header sheet group products in the panel's counter category order and show category subtotals, a manually entered **Credit Payment** line, and a **GRAND TOTAL**. Use **Prepare** then **Check and lock** to store the logged-in preparer/checker and timestamps. The checked approval is immutable, while legitimate later `InventoryService` ledger postings remain visible and are flagged as changes since checking. CSV uses formula neutralization. Cash count and on-call wages are linked in the admin sidebar; cashiers also have **Cash count** in their sidebar.

Daily inventory calculations come only from `inventory_movements` (not current `products.stock`): **Beginning** = sum of movements strictly before date 00:00; **Additional** = positive `stock_in`; **Total Stock** = Beginning + Additional; **Withdrawn** = positive amount of `waste` and `stock_out` (each requires a coded reason and meaningful remarks); **Ending** = ledger balance at the end of the day, labeled *counted* if the day's `PHYSICAL-COUNT` adjustment was recorded, *system* otherwise. Counts, even when their difference is zero, produce a `PHYSICAL-COUNT` ledger event. Counts and all other adjustments do not appear in Additional or Withdrawn. **Sold** = Total Stock − Withdrawn − Ending; **POS sold** = sale quantity minus cancellation restocks; **variance** = Sold − POS sold and is highlighted if nonzero. **Unit cost** comes from a complete recipe first, then admin-set `standard_unit_cost`, otherwise unknown; **Total Cost** = Sold × Unit Cost; **Revenue** = actual computed Sold × configured selling price (see bundle rule); **estimated Net Profit** = Revenue − Total Cost for costed products only. Unknown cost stays blank (—), and separately summed uncosted revenue is *not profit*. Withdrawal reason codes are damaged, expired, catering, transfer, return to supplier, staff meal and spoilage; free-text notes on old ledger rows remain as legacy remarks.

Products support `stock_unit` (pcs/servings), nullable preset unit cost and paired nullable `bundle_quantity`/`bundle_price`. For bundles (for example, Lumpia 3 for ₱20), line total for quantity `q` is `floor(q / bundle_quantity) × bundle_price + (q mod bundle_quantity) × products.price`; add-on prices are still charged once per piece. In POS, cart, checkout and receipts, the server-calculated `order_items.line_total` is authoritative. A nonmultiple bundle quantity when single-piece price is zero cannot be purchased; the cart warns and the server refuses the order. The profit report uses immutable sale-time cost snapshots and item totals, including a separate preset-cost status.

At **Cash count**, cashiers prepare *today's* count; admins inspect any date and approve it. Enter whole-piece counts for ₱1,000/500/200/100/50/20/10/5/1. Server totals are calculated from denominations, never posted totals. Credit Sales names/amounts/remarks are recorded separately and do not alter cash-only payment enums or POS paid sales. Expected cash = total of paid orders dated by **orders.created_at** on the selected Manila business date, matching the Sales tab (including pickup, delivery, and any online orders paid in cash). Counted = denomination total; Over/(Short) = Counted − Expected. Paid-order expected totals can be grouped by `orders.cashier_id` but a shared till count is not attributed to individual cashiers. A checked count is locked; an admin must give a reason to reopen, stored in `cash_count_revisions` (and referenced in audit logs), then only admins may edit the previously checked count. Print shows the paper form's denominations, manually recorded credits and signatures. JSON denomination and credit lines are stored together transactionally with their recalculated totals so a single daily record cannot have half-written lines; audit events never store customer credit names/details.

At **On-call wages**, an administrator first enters a *real approved rate* in **Settings → Approved on-call hourly rate**; there is **no seeded wage rate**. This independent page works even when `attendance_enabled` is off and does not create users or attendance punches. Each record snapshots hourly rate and calculates `round_half_up(rate × (hours × 60 + additional_minutes) / 60, 2)` on the server, requiring hours 0–24, additional minutes 0–59 and nonzero duration. Filter dates, print and export formula-safe CSV; values are wages before deductions.

**Explicit counter item seeder, only after written confirmation**: `php spark db:seed CounterItemCatalogSeeder` (or `php spark seed CounterItemCatalogSeeder` on CI4 installations that expose that shorthand). It is intentionally **not** in `DatabaseSeeder::SEEDERS` or the default `./cafe db seed` path. It inserts only missing slugs, in category sort order, with sheet prices and units; never writes stock, standard costs or nutrition. All `(confirm)` products and all products with missing prices start unavailable (except Lumpia, which has the specified bundle and no single price). Opening stock must be entered separately through `InventoryService::opening()` after actual counts are approved. Review the handwritten Healthika, Banana Turon, Hotdog, Tinola Isda and Pinakbet entries with the panel; set consignment `standard_unit_cost` to the amount actually payable to the consignor.

**Formula note:** the panel's supplied test sample is arithmetically inconsistent: 150 Beginning + 20 Additional is **170**, not 165; after 5 Withdrawn and 30 Ending, Sold is **135**, not 130. This implementation obeys the written definitions instead of silently double-subtracting withdrawals. With an Ending count of **35**, Sold is **130**, revenue ₱1,300 at ₱10 and cost ₱780 at ₱6 (net ₱520). Correct the sample before acceptance testing.
