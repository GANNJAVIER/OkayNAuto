# OkayNAuto

**An Integrated Web-Based Inventory, Purchasing, Sales, and Billing Management System for FJP Auto Supply & General Merchandise.**

A locally deployed web system for a single store. Stack: **Laravel 13 · PostgreSQL · Blade · Bootstrap 5 · JavaScript · Chart.js** (bundled with Vite).

> **Status: frontend-first phase.** Every screen is built and navigable with sample data.
> Forms post to real routes but nothing is saved yet. No database is required to run the app.

## Modules

| # | Module | Screens |
|---|---|---|
| 1 | Dashboard | KPIs, 7-day sales, receivables aging, best sellers, low stock, payables due, recent deliveries |
| 2 | Inventory | Products (with unit conversions and pricing), categories, stock movements, physical counts |
| 3 | Purchasing | Purchase orders, delivery receiving (partial/rejected), supplier returns |
| 4 | Suppliers | Supplier list, cost comparison, supplier profile, accounts payable |
| 5 | Sales | Point of sale (cash/credit, pending items), sales history, receipt, returns & exchanges |
| 6 | Customers & Billing | Trusted customers, Statements of Account (printable), customer payments |
| 7 | Reports | Inventory, purchasing, supplier, sales & profit, receivables, billing |
| 8 | Administration | Users, roles & permissions, audit trail, backup & restore, settings |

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

## Project conventions

See **[docs/CONVENTIONS.md](docs/CONVENTIONS.md)** for the folder layout, naming rules, reusable Blade components and the
plan for moving from sample data to PostgreSQL.
