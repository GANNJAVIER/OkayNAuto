# OkayNAuto

**An Integrated Web-Based Inventory, Purchasing, Sales, and Billing Management System for FJP Auto Supply & General Merchandise.**

A locally deployed web system for a single store. Stack: **Laravel 13 · PostgreSQL · Blade · Bootstrap 5 · JavaScript · Chart.js** (bundled with Vite).

> **Status: backend phase 4 (Billing) done.** Every screen is built. PostgreSQL now holds the staff accounts,
> sign-in history, role permissions, the audit trail, Settings and document numbers: sign-in is real (hashed passwords,
> lock after 5 wrong tries, a temporary password must be changed), every page needs signing in, and Users, Roles and
> Settings save for real and write the audit trail. Phase 1 put Inventory and Suppliers on the database: products (with
> unit conversions and price history), categories, stock adjustments, physical counts, suppliers with agents, and what each
> supplier sells at what cost all save, and every stock change is a row in a read-only stock ledger. Phase 2 put
> Purchasing and Accounts Payable on the database: purchase orders, cancelling or closing them, deliveries (one save puts
> the accepted items into stock, gives the products their delivered cost and adds the supplier invoice), supplier
> returns (replaced or credited against the invoice) and supplier payments and voids. Phase 3 put Sales and the trusted
> customers on the database: the point-of-sale sale (cash or credit, discounts, short stock kept as pending items and
> released later), cancellations that wait for the owner, returns and exchanges, adding and editing customers, and the
> owner's one-time credit for a customer on credit hold. Phase 4 put Billing on the database: customer payments (applied to
> the oldest receipts first; any excess is an advance that pays the next credit sales), correcting or voiding a payment,
> refunding an advance, month-end statements built from the saved sales and payments, and the owner's corrections to an
> issued statement. Backup & Restore makes and restores real pg_dump backups (phase 5). Roles & Permissions are
> enforced: each role sees only its menu, pages and buttons (others get a "no access" page), and cost and profit are the
> owner's. Next: phase 5 (see the [backend plan](https://claude.ai/artifact/EXZbdupjqBDMBHSVq5D5cY)).
> Every screen fits a phone (390px) and a tablet (768px), every field has a label for screen readers, all text
> meets the WCAG AA contrast ratio (4.5:1), only Statements of Account and reports have Print buttons, every printed table fits A4 or letter paper (and PDF) without cutting columns, and odd or crafted input
> (such as `?q[]=x` in a list's URL) gets a message instead of an error page.
> The look is an iOS feel in the OkayNAuto navy with automotive touches: white rounded cards on a light grey page,
> large titles, segmented controls, app-style icon tiles in the sidebar, a dashboard "instrument cluster" with a
> speedometer and shortcuts, a car drawing on the login page, and the bundled Inter font (works offline).
> See `docs/CONVENTIONS.md`, section 8.

## Modules

| # | Module | Status |
|---|---|---|
| 1 | Dashboard | Built: period picker (today, this week, this month or custom dates) for net sales (after discounts and refunds) and the net-sales chart (at least 7 days), receivables aging, best sellers for the same period (the top of the Sales & Profit report), low stock, recent transactions, supplier payments due, recent deliveries. Every card reads the owning module's service (Sales, Customers & Billing, Suppliers, Purchasing, Inventory), so it always matches those modules |
| – | Login | **On the database:** username and hashed password; every attempt is recorded in the user's sign-in history; 5 wrong passwords in a row lock the account (Settings > Security); a locked (`joel`) or deactivated (`liza`) account gets its own message; a wrong username gets the same words as a wrong password; someone with a temporary password must choose their own first (`/account/password`); signing out ends the session; at most 10 tries a minute from one computer |
| – | Reusable components | Built: layouts, sidebar, top bar, `x-page-header`, `x-card`, `x-stat-card`, `x-data-table`, `x-status-badge`, `x-modal`, `x-chart`, `x-filter-bar`, `x-money`, `x-empty-state`, `x-pagination` (15 rows a page, filters kept; on Sales History, Audit Trail, Stock Movements, Customer Payments and Accounts Payable), `x-form.*`, `x-period-picker` (with `App\Support\Period`), `x-gauge` (speedometer), `x-car-art`; document numbers (SR-0154, PO-0062…) come from one helper, `App\Support\DocumentNumber`; CSV downloads that open in Excel from `App\Support\Csv`; PDF is the browser's "Save as PDF" in the print dialog; sales figures (gross, discounts, refunds, net, cost, profit) for any dates from one calculation, `App\Services\Sales\SalesFigures` |
| 2 | Inventory | **On the database (phase 1).** Products list, details with supplier costs and price history, add and edit with unit conversions (e.g. 1 box = 12 bottles, shown on the product page and when receiving deliveries; a new product starts at the 25% default markup; selling price = cost + a 5–30% markup, rounded to the nearest ₱5; rates and the low-stock level (5 or fewer) in `config/okaynauto.php`), Categories (22 fixed categories with product totals, add form), Stock Movements (history read from Sales and Purchasing, so stock on hand adds up; type, date and search filters; stock adjustment form, since other movements are recorded in their module), Physical Counts (list, count sheet with variances, new count; finishing posts the variances to stock). Products, categories, adjustments and counts save and write the audit trail; stock changes only through the stock ledger (`StockLedger`), never below zero. Sales, returns and deliveries since Dec 1 are seeded into the ledger from the seeded Sales and Purchasing records; new ones post their own movements |
| 3 | Purchasing | **On the database (phase 2).** **Purchase Orders** (list with status and supplier filters and late orders; new order with line items, low-stock shortcuts and live totals; order page with ordered, received, rejected and outstanding per product, deliveries, supplier returns and history; cancel or close the rest with a reason), **Receive Delivery** (against an open order: partial deliveries, rejected items with a reason, changed costs, invoice total with a reason for any difference), **Supplier Returns** (from a delivery, only items accepted and still in stock; replacement or credit; mark replacement received). Each delivery is a supplier invoice in Accounts Payable and a stock-in in Inventory; Suppliers' purchase history and the dashboard's recent deliveries come from this module. Orders, cancellations, deliveries, supplier returns and replacements save in one transaction each and write the audit trail |
| 4 | Suppliers | **On the database (phases 1 and 2):** supplier list, add/edit form with agents, supplier details (products, invoices, payments, purchase history), price comparison, accounts payable list and invoice page with record/void payment, by check only (invoices are built from Purchasing deliveries; each supplier has 30, 60, 90 or 120 days, so the due date is set from the delivery date). Products are Inventory's; each supplier's cost is its latest delivery (from Purchasing) or a newer quote. Adding and editing suppliers, deactivating them, adding, re-costing or removing their products, and recording or voiding payments save and write the audit trail. A supplier return for credit lowers its invoice's balance |
| 5 | Sales | **On the database (phase 3).** **New Sale** (product search, cart, cash with change or credit for trusted customers, credit hold check (no credit limit for trusted customers; walk-ins pay in full), discount with reason and owner approval, short stock recorded as pending items), **Sales History** (today's totals, cash/credit/pending/cancellation filters, date and search filters), **Receipt** (release pending items; cancellation request, owner approve/reject; owner-only cost and profit), **Returns & Exchanges** (list, return from a receipt within 7 days with refund at the receipt price or exchange, only sellable items restocked). Credit sales are the receipts in Customers & Billing (one list, `SaleRecords`, read by both; each line keeps the unit price and unit cost of the moment of the sale); the dashboard's sales figures come from this module (`SalesFigures`). A sale locks the product rows, sells what is on hand and keeps the rest pending (two cashiers selling the last item never take stock below zero); sales, releases, cancellation requests and the owner's decisions, and returns save in one transaction each, move stock through the stock ledger and write the audit trail |
| 6 | Customers & Billing | **On the database (phases 3 and 4).** **Customers**: list with balances, overdue and credit hold; profile with aging, unpaid receipts and payments; add and edit; the owner allows one credit sale for a customer on hold; refund an advance. **Statements of Account** (final month-end and as-of, printable, with issue date and how to pay; owner-only correction of an issued SOA, printed on that month's statement). **Customer Payments** (cash or check; list, receive payment applied to the oldest receipts first, any excess kept as an advance that pays the next credit sales; payment details; correct a payment (the old values stay in its history) or void it (it stays listed, marked voided, and counts for nothing); a payment whose advance was already refunded cannot be cut below the refund). Payments are not stored as allocations: the ledger (`Ledger`) replays sales, payments and refunds by date, so a correction or void re-applies everything after it. Billing is monthly: the month-end SOA is handed to the customer and due 7 days after the month ends; an unpaid month rolls into the next SOA (e.g. an October – November SOA). The dashboard receivables come from this module. Payments, corrections, voids, refunds and SOA corrections save in one transaction each and write the audit trail; Inventory/Billing staff at "Owner approval" tick that the owner approved a correction, void or refund |
| 7 | Reports | Built (frontend, sample data): **Overview** (this month's net sales and gross profit, receivables, payables) and six report pages, each with stat cards, tables with totals, Print / PDF and Export CSV for Excel on every table. **Sales & Profit** (by day, week or month with chart; products sold; cash and credit; returns), **Inventory** (current stock and value, low stock, stock in/out by product, movements, count variances), **Purchasing** (by supplier, orders, deliveries, supplier returns), **Suppliers** (unpaid invoices by due date, supplier list, price comparison), **Receivables** (balances, aging by customer with chart, payment history, collections by method), **Billing** (month-end statements by month). Dates come from the shared period picker (default: this month). Reports own no data: every table reads the owning module's service, and sales numbers come only from `SalesFigures` |
| 8 | Administration | **On the database (phase 0):** Users, Roles & Permissions, Audit Trail and Settings; every save is in one transaction and writes the audit trail (who, when, IP, device, before and after, reason), and the audit trail cannot be changed or deleted (a database trigger). Backups are real `pg_dump` files and restores run `pg_restore` in one transaction (phase 5; see Backup & Restore below). **Users**: list, add/edit with role picker, user page (activity, sign-in history, access), reset password, unlock, deactivate/reactivate; your own role and the last active owner are protected. **Roles & Permissions**: role cards, permission matrix, edit Cashier and Inventory/Billing levels (Allowed / Owner approval / No access), reset to defaults; Owner is always full access and owner-only permissions cannot be given away. The levels are enforced at once on every page, menu link, button and cost or profit figure; creating purchase orders starts as owner-only until the client decides. **Audit Trail**: read-only log grouped by day with user, module, event and date filters, Export CSV of the filtered entries (opens in Excel), entry page with before/after changes and related entries. **Backup & Restore**: back up now, daily schedule with USB copy, history with failed backups, download, restore (type RESTORE + reason, safety copy first), restore from file, delete (not the newest good backup), restore history. **Settings**: store information, sales & receipts, pricing (markup choices), billing & credit, inventory, security, each saved on its own; saved values apply to every request (`ApplySettings`) |

## Requirements

- PHP 8.3+ with `pdo_pgsql`, `mbstring`, `intl`
- Composer 2
- Node.js 20+ and npm
- PostgreSQL 15+ (the app and the tests need it)

## Setup

1. Create the owner account of the tables and its two databases (once, as `postgres`, in pgAdmin's Query Tool or psql).
   It needs `CREATEROLE` to create the website's limited roles; already made `okaynauto` without it? Run
   `ALTER ROLE okaynauto CREATEROLE;` as `postgres`.

   ```sql
   CREATE ROLE okaynauto LOGIN CREATEROLE PASSWORD 'choose-a-password';
   CREATE DATABASE okaynauto OWNER okaynauto;
   CREATE DATABASE okaynauto_test OWNER okaynauto;   -- for php artisan test
   ```

2. Install and build:

   ```bash
   composer install
   npm install
   cp .env.example .env        # then set DB_PASSWORD to the password above
   php artisan key:generate
   php artisan migrate --seed  # tables, database roles and the sample records
   php artisan okaynauto:app-login  # the website signs in as okaynauto_web from now on
   npm run build
   php artisan serve
   ```

Open http://127.0.0.1:8000 and sign in as `owner` (or `maricel`, `ana.reyes`…) with the sample password
`okaynauto2026` (`DatabaseSeeder::SAMPLE_PASSWORD`; development only). `php artisan migrate:fresh --seed` puts the
sample records back.

**Database logins.** The website does not sign in to PostgreSQL as the owner of the tables. `okaynauto:app-login`
gives the limited login `okaynauto_web` a random password (never shown) and writes `.env`: `DB_USERNAME` and
`DB_PASSWORD` become `okaynauto_web`'s, and the owner's login moves to `DB_OWNER_USERNAME` and `DB_OWNER_PASSWORD`,
which only migrations, seeders and the tests' database setup use (the old `.env` is kept as `.env.backup`). Each
request then runs as the signed-in user's database role (`okn_owner`, `okn_cashier` or `okn_inventory_billing`). The
roles and their privileges are in `database/migrations/2026_12_15_000100_create_database_roles.php`.

`DB_HOST` is `::1` (this computer, IPv6): PostgreSQL's `pg_hba.conf` here accepts `::1` but not `127.0.0.1`, and
`localhost` can resolve to the network address. If you get "no pg_hba.conf entry for host", check `DB_HOST`.

For live CSS/JS reloading, run `npm run dev` alongside `php artisan serve`.

`.env.example` has `APP_DEBUG=false`. On your own computer, set `APP_DEBUG=true` in `.env` to see error details.

## Installing at the store

The store computer gets the same steps, with these `.env` values:

| Setting | Value | Why |
|---|---|---|
| `APP_ENV` | `production` | Laravel's safe defaults for a live system |
| `APP_DEBUG` | `false` | An error must not show code, passwords or settings on screen |
| `SESSION_LIFETIME` | `30` | Sign out after 30 minutes without activity until Settings > Security is saved (then its value is used) |

Run `php artisan migrate` without `--seed`: the sample accounts and records are for development only. The owner
account is created on install and its password set by the owner (phase 5 adds the command). Then run
`php artisan config:cache` and `php artisan view:cache`, and before each install run `composer audit` and `npm audit`.
Do not start XAMPP's Apache on that computer: it would serve project files such as `.env` to the network.

Backups: in Administration > Backup & Restore, set the backup folder (on a second drive) and the USB folder, then keep
`php artisan schedule:work` running on the store computer (for example as a Windows Task Scheduler task at sign-in):
it starts the daily automatic backup at the set time. If PostgreSQL is not in `C:\Program Files\PostgreSQL`, set
`PG_BIN` in `.env` to the folder of `pg_dump.exe`.

## Tests and code style

```bash
php artisan test
vendor/bin/pint
composer audit && npm audit   # known security advisories in the packages (none as of Laravel 13.46)
```

The tests run on the `okaynauto_test` database (see Setup): it is built and seeded once per run, every test's changes
are rolled back, and each test is signed in as the sample owner (`tests/TestCase.php`). `tests/Feature/FoundationTest.php`
checks the phase 0 rules: the audit trail cannot be changed or deleted, document numbers never repeat, and saved
Settings apply to every request. `tests/Feature/BillingSavingTest.php` checks phase 4: a payment clears the oldest
receipt first, November's statements match the sales and payments entered, an advance pays the next credit sale, a voided
payment stays listed and its receipts are unpaid again, a corrected payment keeps what it said before, refunded advances
cannot be taken back by a correction or void, and only the owner corrects an issued statement; each refuses bad input and
the wrong role and writes the audit trail. `tests/Feature/SalesSavingTest.php` checks phase 3: a sale lowers stock and keeps its
price and cost, a credit sale adds to the customer's balance, short stock becomes pending items released when stock
arrives, two sales racing for the last items never take stock below zero, credit hold and the owner's exception,
discounts, cancellations that wait for the owner, returns and exchanges, and customers; each refuses bad input and the
wrong role and writes the audit trail. `tests/Feature/PurchasingSavingTest.php` checks phase 2: orders, cancellations,
deliveries (stock, cost and Accounts Payable in one save), supplier returns, replacements and supplier payments save,
refuse bad input and the wrong role, and write the audit trail. `tests/Feature/InventorySupplierSavingTest.php` checks phase 1: products, categories,
adjustments, counts, suppliers and supplier costs save, show on every screen that lists them, refuse bad input and the
wrong role, and write the audit trail; the stock ledger cannot be changed and stock never goes below zero.
`tests/Feature/RoleEnforcementTest.php` signs in as the sample cashier (`maricel`) and
Inventory/Billing user (`ana.reyes`): each sees only its menu, pages, buttons and figures, a changed level applies at once,
and owner-only permissions stay with the owner.
`tests/Feature/AccessibilityAndInputTest.php` opens every screen: each field must have a label, each chart must give its figures in words, the theme's text
colours must reach 4.5:1 contrast, only SOAs and reports have Print buttons, printed tables must fit the paper width, and lists and forms must survive crafted input.
`tests/Feature/SalesFiguresTest.php` checks that sales figures agree on every screen (sales, returns, dashboard) and
that past sales keep their stored cost; `tests/Feature/ReportsTest.php` checks that every report matches its module and
that the CSV is the table on screen; `tests/Unit/CsvTest.php` checks CSV quoting and that text never becomes an
Excel formula.

## Team docs

- [OkayNAuto Module Checklist and Status](https://claude.ai/artifact/8BdSTDh9u54w3uMWbY8nba): owners, status and checklists per module
- [OkayNAuto Team Briefing: Project Setup and Status](https://claude.ai/artifact/TPEx3hBtCsBq6fmDwvA6nm): setup, known errors, where files are

**After every change, update the docs** (tick your checklist items, set your module's status, update this README or
`docs/CONVENTIONS.md` if the structure changed) and tell the team in chat what changed.

## Project conventions

See **[docs/CONVENTIONS.md](docs/CONVENTIONS.md)** for the folder layout, naming rules, reusable Blade components and the
plan for moving from sample data to PostgreSQL (section 1).

## Database structure

**[docs/DATABASE.md](docs/DATABASE.md)** lists every table with its columns, keys, checks, indexes and triggers, plus an
entity-relationship diagram (Mermaid, shown as a diagram on GitHub). It is generated from the live database: after a
migration, run `php artisan migrate:fresh --seed`, then `php database/schema-doc.php`. **[docs/DATA-FLOW.md](docs/DATA-FLOW.md)**
lists the external entities, processes and the tables each one reads and writes, for the data-flow diagrams.

## Generated sales history (1,000,000 receipts)

`php artisan okaynauto:generate-history` loads 1,000,000 receipts from Jan 1, 2024 to now with PostgreSQL's
`generate_series()` (stored procedure `generate_sales_history`, in
`database/migrations/2026_12_15_000300_create_sales_history_generator.php`). They use the existing five trusted
customers, ten suppliers' products, cashiers and owner, and leave today's balances and stock untouched. It takes about
two minutes and adds about 400 MB. The generated receipts are numbered from SR-1000001, so the app's own numbers never
meet them; `--remove` takes them out again, and `--total=5000` makes a smaller set. It is not part of
`migrate:fresh --seed` and the tests do not need it.

With the history loaded every screen still opens in about a second (Statements and the Billing report, which replay
every credit sale, in about three): the Sales History, dashboard, reports and Billing page, filter and total inside
PostgreSQL with stored functions and indexes (`database/migrations/2026_12_15_000400_create_read_functions.php`), and
each sale keeps its own totals (trigger `sale_items_totals`). To show the indexes at work:

```
psql -h ::1 -U okaynauto -d okaynauto -f database/demo/index-timings.sql
```

It runs each query with its index, then drops the index inside a transaction, runs it again and rolls back (with the
1,000,000 receipts: the newest page 0.2 ms with the index, 250 ms without; the totals row 0.24 s from the stored totals,
2.4 s adding up the lines).

## Saving: stored procedures

The website never writes to a table itself. Its database roles may only read the tables; every INSERT, UPDATE and
DELETE is a stored procedure (`database/migrations/2026_12_15_000500_create_write_procedures.php`, 51 procedures such as
`sale_add`, `customer_payment_add`, `delivery_add`, `user_change`). Each one checks its input and the acting user,
refuses with a message the form shows under the right field, and runs inside the saving transaction, so a refusal
undoes the whole save. Each role runs only the procedures of its job: a cashier cannot run `user_unlock` or
`setting_save`. The PHP side calls them through `App\Support\Procedure::call()`. To show it:

```
psql -h ::1 -U okaynauto -d okaynauto -f database/demo/write-procedures.sql
```

It plays the cashier role: direct writes are denied, a procedure saves, bad input is refused in words, a failed sale
leaves nothing behind, and an owner-only procedure is denied. Everything is rolled back at the end.

## Backup & Restore

Administration > Backup & Restore (owner only) makes real backups: **Back up now** and the daily automatic backup run
`pg_dump` into the backup folder (custom format, about 23 MB and 5 seconds with the 1,000,000 receipts) and copy the file
to the USB folder when that is on; the schedule keeps the newest automatic backups and deletes older ones. **Restore**
(a listed backup, or a `.dump` file from the USB drive) first checks the file is an OkayNAuto backup, makes a safety copy
of the current data, then runs `pg_restore --clean --single-transaction`: if anything fails, nothing changes (about
30 seconds with the 1,000,000 receipts). The backup history and the audit entries made since the copy are kept. Backup
and restore run as the owner of the tables (`DB_OWNER_*`), because a restore drops and recreates them: this is the only
part of the website that uses that login. Their history is written through owner-only stored procedures
(`database/migrations/2026_12_15_000600_create_backup_procedures.php`). `php artisan okaynauto:backup --now` makes an
automatic backup by hand. The sample backups in the history have no files, so they cannot be downloaded or restored.

## High availability (standby on laptop B)

A second laptop keeps a standby copy of the database by PostgreSQL streaming replication (asynchronous, slot
`laptop_b`, login `okn_replica`). Backup & Restore shows whether it is streaming and how far behind it is. If the main
laptop's database fails, promote laptop B (`SELECT pg_promote();`) and run
`php artisan okaynauto:use-database <laptop B's address>`, which points the website at it after checking it is a
primary. Setup, monitoring, the failover steps and the way back are in
**[docs/HIGH-AVAILABILITY.md](docs/HIGH-AVAILABILITY.md)**.
