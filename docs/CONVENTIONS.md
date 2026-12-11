# OkayNAuto: coding conventions

These rules keep the eight modules consistent while several people build screens in parallel.
When in doubt, copy the pattern of the Dashboard module (route → controller → service → view), which is the reference.

## 0. Module status and ownership

| Module | Status |
|---|---|
| Dashboard | Built: owns no data; every card reads the owning module's service (Sales, Billing, Suppliers, Inventory) |
| Login | Built (stub: any username/password signs in) |
| Reusable components, layouts, sidebar | Built |
| Inventory | Built (sample data): Products (list, details, edit; price = cost + markup from `okaynauto.markup_rates`, rounded to the nearest ₱5), Categories (the 22 categories are in `CategoryService::NAMES`), Stock Movements, Physical Counts. Forms validate (unique category and SKU, no stock below zero, a finished count needs every product), then answer with `pending()` |
| Customers & Billing | Built (sample data): Customers, Statements of Account, Customer Payments. Records in `Services/Billing/Ledger`; rules in section 12. Forms validate (unique customer name, owner approval, check or transfer number), then answer with `pending()` |
| Suppliers | Built (sample data): Supplier List, Price Comparison, Accounts Payable. Records in `Services/Suppliers/SupplierService`; forms validate, then answer with `pending()` |
| Administration | Built (sample data): Users, Roles & Permissions, Audit Trail, Backup & Restore, Settings. Records in `Services/Admin/*Service`; forms validate, then answer with `pending()`. Shared: `admin/_confirm-modal` (reason and typed-word confirmation), `admin/_preview-states`, `js/pages/admin.js`. Rules: users are never deleted; you cannot change your own role or deactivate yourself; the last active owner keeps the Owner role; the Owner role is not editable and owner-only permissions stay owner-only; audit entries have no edit or delete routes; a restore needs the word RESTORE and a reason; the newest good backup cannot be deleted |
| Sales | Built (sample data): New Sale (POS), Sales History, Receipt (printable, release pending items, cancellation request and owner approval), Returns & Exchanges (list, new return from a receipt, printable return slip). Records in `Services/Sales/SaleService` and `ReturnService`; forms validate, then answer with `pending()`; rules in section 13 |
| Purchasing, Reports | **Placeholder**: each sidebar link opens a "not built yet" page |

Placeholders live in `routes/modules/<module>.php` as `Route::view(..., 'coming-soon', ...)` lines. To build a screen,
replace its line with a controller route **with the same URL and route name**. The sidebar, top bar and dashboard link
to those names, so nothing else needs to change.

## 1. Development phases

| Phase | What happens | What changes |
|---|---|---|
| **1. Frontend first (current)** | All screens built as Blade views with sample data | `app/Services/*` return `SampleData` objects; forms post to real routes that answer with `$this->pending()` |
| **2. Backend** | Migrations, Eloquent models, validation, auth, roles | Service method bodies switch to Eloquent; controllers get Form Requests and real redirects |

Views and controllers should **not** need rewriting in phase 2. That is why:

- Controllers never build data themselves. They call a **Service**.
- Services return objects (`$product->name`) and Collections (`$order->items->sum('total')`), the same shape Eloquent returns.
- Status values are **enums** (`App\Enums\*`), the same as Eloquent enum casts.

## 2. Folder map

```
app/
  Enums/                    Role, PaymentType, BalanceStatus, StockStatus, MovementType, CountStatus, PaymentMethod, PaymentTerm, SupplierStatus, UserStatus, SignInResult, PermissionLevel, AuditEvent, BackupStatus, BackupType, SaleStatus, ItemCondition, ReturnResolution (add your module's statuses here)
  Http/Controllers/         DashboardController, Auth/LoginController; add <Module>/ folders (Inventory, Purchasing, …)
  Services/<Module>/        business logic + data access (module services hold sample data for now; DashboardService only reads other modules' services)
  Support/                  Navigation (sidebar menu), Format (money/date), SampleData (phase 1 only)
  View/Components/          class-based Blade components (Sidebar)
config/okaynauto.php        store info, currency, demo user
routes/web.php              guest routes + includes routes/modules/*.php
routes/modules/<module>.php one route file per module
resources/
  scss/                     abstracts/ → Bootstrap → base/ → layout/ → components/ → pages/ → _print
  js/app.js                 global entry (Bootstrap, charts, confirm, password toggle)
  js/components/            reusable behaviours, auto-initialised from data-* attributes
  js/pages/                 page-specific entries (register in vite.config.js), loaded with @vite inside @push('scripts'); suppliers.js is the example
  js/utils/                 helpers (formatPeso)
  views/layouts/            app (sidebar shell), guest (login)
  views/partials/           topbar, flash
  views/components/         x-page-header, x-card, x-stat-card, x-data-table, x-status-badge, x-modal,
                            x-chart, x-filter-bar, x-money, x-empty-state, x-form.input/select/textarea
  views/coming-soon.blade.php  placeholder page for modules not built yet
  views/<module>/<resource>/  index, create, edit, show, _form
public/images/logo.png
```

## 3. Naming

| Thing | Convention | Example |
|---|---|---|
| Controller | Singular PascalCase + `Controller`, in module namespace | `Purchasing\PurchaseOrderController` |
| Service | `<Entity>Service` in `App\Services\<Module>` | `Billing\StatementService` |
| Model (phase 2) | Singular PascalCase | `PurchaseOrder`, `StockMovement` |
| Table (phase 2) | Plural snake_case | `purchase_orders`, `stock_movements` |
| Column | snake_case; FKs `<entity>_id`; money `decimal(12,2)`; dates `*_at` / `*_date` | `supplier_id`, `received_at` |
| Enum | Singular PascalCase, string-backed, with `label()` (and `color()` for badges) | `SaleStatus::PartiallyReleased` |
| URL | kebab-case, plural resources | `/purchasing/purchase-orders/31` |
| Route name | `module.resource.action` | `purchasing.orders.show` |
| View | kebab-case folders mirroring the route name | `purchasing/orders/show.blade.php` |
| Partial | Leading underscore | `inventory/products/_form.blade.php` |
| Blade component | kebab-case, `x-` prefix | `<x-stat-card>` |
| CSS class (custom) | `ona-` prefix, BEM-ish | `.ona-stat__value` |
| SCSS partial | Leading underscore | `layout/_sidebar.scss` |
| JS file | kebab-case | `pages/sales-pos.js` |
| JS hooks | `data-*` attributes, not classes or ids | `data-pos-cart`, `data-confirm` |

## 4. Routes

- Use `Route::resource()` with `->only()` / `->except()`. Never expose `destroy` for transactions:
  **completed transactions are never permanently deleted**. Use cancel/return actions plus the audit trail.
- Register fixed paths (`/sales/returns`) **before** a resource wildcard (`/sales/{sale}`).
- Numeric route parameters are constrained globally in `AppServiceProvider`.
- All module routes are in one group in `routes/web.php`. Add `auth` (and role) middleware there in phase 2.

## 5. Controllers

- Thin: inject the Service, return `view('module.resource.action', [...])`.
- Write actions (`store`, `update`, `pay`, …) return `$this->pending('route.name')` in phase 1.
- Phase 2: validate with Form Requests (`App\Http\Requests\<Module>\StoreProductRequest`).

## 6. Views

```blade
@extends('layouts.app')

@section('title', 'Products')

@section('content')
    <x-page-header title="Products" :breadcrumbs="['Inventory' => null, 'Products' => null]">
        <a href="{{ route('inventory.products.create') }}" class="btn btn-primary">Add product</a>
    </x-page-header>

    <x-card flush>
        <x-data-table>
            <x-slot:head><th>Name</th><th class="ona-num">Price</th></x-slot:head>
            @foreach ($products as $product)
                <tr><td>{{ $product->name }}</td><td class="ona-num">@money($product->price)</td></tr>
            @endforeach
        </x-data-table>
    </x-card>
@endsection

@push('modals') … @endpush
@push('scripts') @vite('resources/js/pages/….js') @endpush
```

- Money: `@money($amount)` or `<x-money :amount="…" />`. Dates: `@date($value)` / `@date($value, 'M d, Y g:i A')`.
- Numbers and money columns use `class="ona-num"` (right-aligned, tabular figures).
- Status badges: `<x-status-badge :status="$enum" />`.
- Every form has `@csrf`; `PUT` forms add `@method('PUT')`.
- Never hard-code the store name or currency. Use `config('okaynauto.*')`.
- List pages show three states: records, empty (with a next step) and a loading error. In phase 1 the Suppliers
  pages and the Administration lists accept `?preview=empty|error` (the "Preview state" menu, `suppliers/_preview-states.blade.php`)
  so reviewers can see them; remove it in phase 2.
- Confirmations for destructive or important actions use a modal (see `suppliers/_confirm-modal.blade.php`),
  and voiding asks for a reason. A form inside a modal posts a hidden `_modal` field, and the page has `<div hidden data-reopen-modal="{{ old('_modal') }}"></div>`: the global `js/components/reopen-modal.js` then reopens that modal on errors (confirm dialogs, ids ending in `-confirm`, are reopened by their page script).
- Cost and profit columns are owner-only. Leave a `{{-- owner only --}}` comment so they are easy to gate in phase 2.

## 7. Sidebar and roles

The menu is defined once in `App\Support\Navigation`. To add a screen: add the route, then add a child entry with
`label`, `route` and `active` pattern. Each module lists the `Role` cases that can see it.
Roles are **not enforced** yet. Until auth exists, the placeholder user comes from `config('okaynauto.demo_user')`.

## 8. Styling

- Bootstrap 5.3 utilities first. Add custom SCSS only when utilities aren't enough.
- Brand colours live in `resources/scss/abstracts/_variables.scss` (also exposed as `--ona-*` CSS variables).
- Print styles (receipts, SOA, reports) are in `resources/scss/_print.scss`. Use `d-print-none` to hide extras.

## 9. JavaScript

- No inline `onclick` handlers except `window.print()`. Use `data-*` hooks and a module in `js/components` or `js/pages`.
- Charts: use `<x-chart>`. Chart.js is lazy-loaded only on pages that have a chart.
- Format money in JS with `formatPeso()` from `js/utils/format.js`.

## 10. Code style and checks

- PHP: PSR-12 via Laravel Pint. Run `vendor/bin/pint` before committing.
- Editor: `.editorconfig` (4 spaces for PHP/Blade, 2 for JS/SCSS/JSON/YAML).
- Tests: `php artisan test`. Add every new GET screen to `tests/Feature/PageRenderTest.php` (and remove it from the
  placeholder list); a change to a component needs its check in `tests/Feature/ComponentRenderTest.php`.
- Commits: imperative mood, prefixed with the module, e.g. `Sales: add returns screen`.
- Docs: after every change, update the team docs listed in `README.md` (checklist status and ticks, briefing,
  this file) and post a short "Docs updated" note in the team chat.

## 11. Prices and costs

- A product's selling price is never typed in: it is **cost + markup** (a percent from `okaynauto.markup_rates`),
  rounded to the nearest ₱5 by `ProductService::priceFor()`. Use that method everywhere a price is worked out.
- When a product's cost changes (edited, or a delivery arrives at a new cost) or its markup changes, the selling
  price changes with it, and a price-history entry is added (date, cost, markup, price, who and why).
- **Past transactions keep their amounts.** Every sale line stores the `unit_price` and `unit_cost` at the moment
  of the sale, and every purchase or delivery line stores its `unit_cost`. Receipts, returns, SOAs, profit reports
  and stock value history read these stored amounts, never the product's current price or cost.
- A return or exchange refunds the price stored on the original sale line, not today's price.

## 12. Customer credit and billing

- Only owner-approved (trusted) customers can buy on credit. Each has a credit limit.
- **Billing is monthly.** Every credit sale a customer makes in a month goes on that month's Statement of Account,
  which is printed and handed to the customer in person after the month ends. Payment is due
  `okaynauto.billing_due_days` (7) days after the month ends (November's SOA is due Dec 7), the same for every
  customer (`Ledger::dueDate()`). A receipt is not overdue before that, however early in the month it was made.
- A customer with any overdue receipt is on **credit hold**: the Sales screen must block new credit sales for them
  unless the owner allows an exception (`POST billing/customers/{customer}/credit-exception`).
- A payment is applied to the customer's **oldest unpaid receipts first** (`Ledger::allocate()`). A partial payment
  leaves the rest of that receipt unpaid. Whatever is left after every receipt is paid is an **advance**, kept as credit.
- Aging buckets by days past due: Current, 1–30, 31–60, 60+ (`CustomerService::AGING_BUCKETS`).
- Statements of Account: **final** is the monthly bill: one completed calendar month, with a "Please pay by" date.
  **As-of** runs from the start of a month to a chosen day, as a balance check only (not a bill). Both show previous
  balance, charges, payments, running balance, unpaid receipts and aging.
- **Unpaid months roll into the next SOA.** A statement starts at the oldest month with a receipt still overdue at
  its closing date, so October (due Nov 7) left unpaid when November closes gives an **October – November** SOA
  listing every transaction of both months (`StatementService::coverage()`). A month not yet due is not rolled in.
- The dashboard's receivables card and aging chart read `CustomerService`, so they always match Billing.
- Sample data is written around `SampleData::TODAY` (Dec 7, 2026) so due dates and aging don't drift; real data uses today().

## 13. Sales, pending items and returns

- **Cash or credit.** A cash sale needs the amount received (at least the total) and shows the change. A credit sale
  needs a trusted customer, is refused for a customer on credit hold (until the owner allows an exception) and
  cannot go over their available credit. Walk-in customers pay cash.
- **Every credit sale is a Billing receipt** with the same number, customer, date and total (`Ledger::receipts()`),
  so it goes on that month's SOA. `SalesRulesTest` checks the sample data agrees.
- **Discounts** are an amount off the whole sale with a reason; cashiers need the owner's approval
  (Roles & Permissions: "Give discounts").
- **Pending items.** When stock is short the sale still goes through: the customer pays for everything, what is on hand
  is released now and the rest is pending (status "Pending items"). The receipt page releases pending items when stock
  arrives, never more than is pending and in stock.
- **Sales are never deleted.** A cashier requests a cancellation with a reason; the owner approves (released items go back
  to stock; a credit sale's charge leaves the customer's account) or rejects it with a reason. Cancelled sales stay in
  the history but do not count in totals.
- **Returns and exchanges** start from the receipt, within `okaynauto.return_days` (7) days; later returns need the
  owner's approval. Only released items not yet returned can come back. A refund pays the price stored on the sale line
  (cash, or credited to the account for a credit sale). An exchange gives the same item from stock. Only items marked
  **sellable** go back into stock; **damaged** ones are set aside.
- The dashboard's "Today's sales" and "Recent transactions" read `SaleService`, so they always match the sales history.
- Sample data agrees across modules: every Sales entry in the audit trail and in a user's activity names a real sale or
  return, and every sale's cashier had an active, unlocked account at the time (`SalesRulesTest` checks both).
- **The dashboard owns no records.** Sales totals, the 7-day chart and best sellers read `SaleService`; receivables read
  `CustomerService`; supplier payments due and recent deliveries read `SupplierService` (Purchasing later); low stock reads
  `ProductService`. A new dashboard card must read the owning module's service, never its own list (`DashboardRulesTest`).
- **The audit trail matches the modules.** Billing payment entries (OR-) match Ledger payments (date, amount, who recorded
  them), statement entries name real SOA numbers, and Inventory adjustment and count entries (ADJ-, PC-) match Inventory's
  records. Everyone named in Inventory has a user account (`AuditTrailRulesTest`).
