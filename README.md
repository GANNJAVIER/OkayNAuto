# OkayNAuto

**An Integrated Web-Based Inventory, Purchasing, Sales, and Billing Management System for FJP Auto Supply & General Merchandise.**

A locally deployed web system for a single store. Stack: **Laravel 13 · PostgreSQL · Blade · Bootstrap 5 · JavaScript · Chart.js** (bundled with Vite).

> **Status: frontend-first phase.** The dashboard, login page and reusable components are built with sample data.
> Inventory, Customers & Billing, Suppliers and Administration are built too. Purchasing, Sales and Reports are placeholders, each owned by its own team. No database is required to run the app.

## Modules

| # | Module | Status |
|---|---|---|
| 1 | Dashboard | Built: sales and transaction totals, 7-day sales chart, receivables aging, best sellers, low stock, recent transactions, supplier payments due, recent deliveries |
| – | Login | Built: any username and password signs in (stub) |
| – | Reusable components | Built: layouts, sidebar, top bar, `x-page-header`, `x-card`, `x-stat-card`, `x-data-table`, `x-status-badge`, `x-modal`, `x-chart`, `x-filter-bar`, `x-money`, `x-empty-state`, `x-form.*` |
| 2 | Inventory | Built (sample data): Products list, details with price history, and edit (selling price = cost + a 5–30% markup, rounded to the nearest ₱5; rates in `config/okaynauto.php`), Categories (22 fixed categories with product totals, add form), Stock Movements (history with type, date and search filters; record-movement form), Physical Counts (list, count sheet with variances, new count). Forms are not saved yet |
| 3 | Purchasing | Placeholder |
| 4 | Suppliers | Built (frontend, sample data): supplier list, add/edit form with agents, supplier details (products, invoices, payments, purchase history), price comparison, accounts payable list and invoice page with record/void payment. Not saved yet |
| 5 | Sales | Placeholder |
| 6 | Customers & Billing | Built (sample data): Customers (list with balances, overdue and credit hold; profile with aging, unpaid receipts and payments; add and edit), Statements of Account (final month-end and as-of, printable), Customer Payments (list, receive payment applied oldest first with advances, payment details). Billing is monthly: the month-end SOA is handed to the customer and due 7 days after the month ends; an unpaid month rolls into the next SOA (e.g. an October – November SOA). The dashboard receivables now come from this module. Forms are not saved yet |
| 7 | Reports | Placeholder |
| 8 | Administration | Built (frontend, sample data). **Users**: list, add/edit with role picker, user page (activity, sign-in history, access), reset password, unlock, deactivate/reactivate; your own role and the last active owner are protected. **Roles & Permissions**: role cards, permission matrix, edit Cashier and Inventory/Billing levels (Allowed / Owner approval / No access), reset to defaults; Owner is always full access and owner-only permissions cannot be given away. **Audit Trail**: read-only log grouped by day with user, module, event and date filters, entry page with before/after changes and related entries. **Backup & Restore**: back up now, daily schedule with USB copy, history with failed backups, download, restore (type RESTORE + reason, safety copy first), restore from file, delete (not the newest good backup), restore history. **Settings**: store information, sales & receipts, pricing (markup choices), billing & credit, inventory, security, each saved on its own. Not saved yet |

## Requirements

- PHP 8.3+ with `pdo_pgsql`, `mbstring`, `intl`
- Composer 2
- Node.js 20+ and npm
- PostgreSQL 15+ (not needed until the backend phase)

## Setup

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
npm run build
php artisan serve
```

Open http://127.0.0.1:8000. Any username and password on the login screen goes to the dashboard.

For live CSS/JS reloading, run `npm run dev` alongside `php artisan serve`.

## Tests and code style

```bash
php artisan test
vendor/bin/pint
```

## Team docs

- [OkayNAuto Module Checklist and Status](https://claude.ai/artifact/8BdSTDh9u54w3uMWbY8nba): owners, status and checklists per module
- [OkayNAuto Team Briefing: Project Setup and Status](https://claude.ai/artifact/TPEx3hBtCsBq6fmDwvA6nm): setup, known errors, where files are

**After every change, update the docs** (tick your checklist items, set your module's status, update this README or
`docs/CONVENTIONS.md` if the structure changed) and tell the team in chat what changed.

## Project conventions

See **[docs/CONVENTIONS.md](docs/CONVENTIONS.md)** for the folder layout, naming rules, reusable Blade components and the
plan for moving from sample data to PostgreSQL.
