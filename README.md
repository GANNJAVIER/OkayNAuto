# OkayNAuto

**An Integrated Web-Based Inventory, Purchasing, Sales, and Billing Management System for FJP Auto Supply & General Merchandise.**

A locally deployed web system for a single store. It covers the whole flow of the business: buying stock from
suppliers, selling it over the counter (cash or credit), billing trusted customers monthly and paying suppliers, with
role-based access and a full audit trail.

## Tech stack

| Layer | Technology |
|---|---|
| Backend | PHP 8.3+, Laravel 13 |
| Database | PostgreSQL 15+ (stored procedures, functions, triggers, roles, streaming replication) |
| Frontend | Blade templates, Bootstrap 5, Bootstrap Icons, JavaScript, Chart.js |
| Build | Vite, Sass |
| Testing | PHPUnit, Laravel Pint (code style) |

## Modules

| Module | What it does |
|---|---|
| **Dashboard** | Net sales for a chosen period with chart, receivables aging, best sellers, low stock, recent transactions, supplier payments due and recent deliveries |
| **Inventory** | Products (unit conversions, markup pricing, price history), categories, stock movements and adjustments, physical counts with variances. Every stock change goes through a read-only stock ledger and stock never goes below zero |
| **Purchasing** | Purchase orders, receiving deliveries (partial, rejected items, changed costs), supplier returns (replacement or credit) |
| **Suppliers** | Supplier records with agents and products, accounts payable (invoices from deliveries, payment terms, check payments and voids) |
| **Sales** | Point of sale (cash or credit, discounts with owner approval, pending items for short stock), sales history, receipts, cancellations approved by the owner, returns and exchanges |
| **Customers & Billing** | Trusted customers with balances and credit hold, customer payments (applied to the oldest receipts first, excess kept as advance), payment corrections and voids, monthly Statements of Account |
| **Reports** | Sales & Profit, Inventory, Purchasing, Suppliers, Receivables and Billing reports, printable and exportable to CSV |
| **Administration** | Users, Roles & Permissions, Audit Trail, Backup & Restore, Settings |

**User roles:** Owner (full access), Cashier, and Inventory/Billing staff. Each role sees only its own menus, pages and
buttons; cost and profit figures are owner-only.

## Database features

- **1,000,000 generated receipts** with `generate_series()` (`php artisan okaynauto:generate-history`)
- **Indexes and stored functions** for filtering and totals, so screens stay fast with the full history
- **Stored procedures for all writes**: the website's database roles can only read tables; every INSERT, UPDATE and
  DELETE goes through a procedure that validates input and the acting user
- **Database roles**: `okn_owner`, `okn_cashier`, `okn_inventory_billing`, with the website logging in as the limited
  `okaynauto_web`
- **Triggers**: a tamper-proof audit trail, a read-only stock ledger and per-sale totals
- **Backup & Restore** with `pg_dump` / `pg_restore`, daily automatic backups and USB copies
- **High availability**: a standby on a second laptop via streaming replication, with manual failover

Demo scripts for each feature are in [database/demo/](database/demo/), e.g.:

```bash
psql -h ::1 -U okaynauto -d okaynauto -f database/demo/write-procedures.sql
```

## Requirements

- PHP 8.3+ with `pdo_pgsql`, `mbstring`, `intl`
- Composer 2
- Node.js 20+ and npm
- PostgreSQL 15+

## Setup

1. Create the database owner and databases (once, as `postgres`, in pgAdmin or psql):

   ```sql
   CREATE ROLE okaynauto LOGIN CREATEROLE PASSWORD 'choose-a-password';
   CREATE DATABASE okaynauto OWNER okaynauto;
   CREATE DATABASE okaynauto_test OWNER okaynauto;   -- for the tests
   ```

2. Install and run:

   ```bash
   composer install
   npm install
   cp .env.example .env              # set DB_PASSWORD to the password above
   php artisan key:generate
   php artisan migrate --seed        # tables, database roles and sample records
   php artisan okaynauto:app-login   # switches the website to the limited okaynauto_web login
   npm run build
   php artisan serve
   ```

3. Open http://127.0.0.1:8000 and sign in as `owner` with the sample password `okaynauto2026` (development only).

Notes:

- `DB_HOST` must be `::1`. If you get "no pg_hba.conf entry for host", check this value.
- If PostgreSQL is not installed in `C:\Program Files\PostgreSQL`, set `PG_BIN` in `.env` to the folder containing `pg_dump.exe`.
- Run `npm run dev` alongside `php artisan serve` for live CSS/JS reloading.
- `php artisan migrate:fresh --seed` resets the sample data.
- `php artisan okaynauto:generate-history` loads the 1,000,000 receipts (about 2 minutes, 400 MB); `--remove` deletes them.

## Deploying at the store

Use the same steps with `APP_ENV=production`, `APP_DEBUG=false` and `SESSION_LIFETIME=30`, and run
`php artisan migrate` **without** `--seed`. Then run `php artisan config:cache` and `php artisan view:cache`.

For automatic daily backups, set the backup and USB folders in Administration > Backup & Restore and keep
`php artisan schedule:work` running (e.g. as a Windows Task Scheduler task).

## Tests

```bash
php artisan test     # runs on the okaynauto_test database
vendor/bin/pint      # code style
```

## Documentation

- [docs/DATABASE.md](docs/DATABASE.md): tables, columns, keys, indexes, triggers and the ER diagram
- [docs/DATA-FLOW.md](docs/DATA-FLOW.md): external entities, processes and data stores for the data-flow diagrams
- [docs/HIGH-AVAILABILITY.md](docs/HIGH-AVAILABILITY.md): standby setup, monitoring and failover steps
- [docs/CONVENTIONS.md](docs/CONVENTIONS.md): folder layout, naming rules and reusable components

## Team docs

- [OkayNAuto Module Checklist and Status](https://claude.ai/artifact/8BdSTDh9u54w3uMWbY8nba): owners, status and checklists per module
- [OkayNAuto Team Briefing: Project Setup and Status](https://claude.ai/artifact/TPEx3hBtCsBq6fmDwvA6nm): setup, known errors, where files are
