# OkayNAuto: coding conventions

These rules keep the eight modules consistent while several people build screens in parallel.
When in doubt, copy the pattern of the Dashboard module (route → controller → service → view), which is the reference.

## 0. Module status and ownership

| Module | Status |
|---|---|
| Dashboard | Built (sample data) |
| Login | Built (stub: any username/password signs in) |
| Reusable components, layouts, sidebar | Built |
| Suppliers | Built, frontend only (sample data in `Services/Suppliers/SupplierService`; forms validate, then answer with `pending()`) |
| Inventory, Purchasing, Sales, Customers & Billing, Reports, Administration | **Placeholder**: each sidebar link opens a "not built yet" page |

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
  Enums/                    Role, PaymentType, BalanceStatus, PaymentTerm, PaymentMethod, SupplierStatus (add your module's statuses here)
  Http/Controllers/         DashboardController, Auth/LoginController; add <Module>/ folders (Inventory, Purchasing, …)
  Services/<Module>/        business logic + data access (Dashboard/DashboardService and Suppliers/SupplierService hold sample data for now)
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
  pages accept `?preview=empty|error` (the "Preview state" menu) so reviewers can see them; remove it in phase 2.
- Confirmations for destructive or important actions use a modal (see `suppliers/_confirm-modal.blade.php`),
  and voiding asks for a reason. A form inside a modal posts a hidden `_modal` field so the modal reopens on errors.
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
