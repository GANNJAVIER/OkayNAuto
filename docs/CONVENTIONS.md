# OkayNAuto: coding conventions

These rules keep the eight modules consistent while several people build screens in parallel.
When in doubt, copy the pattern of the Dashboard module (route → controller → service → view), which is the reference.

## 0. Module status and ownership

| Module | Status |
|---|---|
| Dashboard | Built: owns no data; every card reads the owning module's service (Sales, Billing, Suppliers, Purchasing, Inventory) |
| Login | **On the database (phase 0):** `UserService::signIn()` checks the hashed password, records the attempt, locks the account at the Settings limit; refusals per `SignInResult::message()`; `/account/password` for a temporary password (section 7) |
| Reusable components, layouts, sidebar | Built |
| Inventory | **On the database (phase 1):** Products (list, details, add, edit; unit conversions such as 1 box = 12 bottles; price = cost + markup from `okaynauto.markup_rates`, rounded to the nearest ₱5; price history in `product_prices`), Categories (table `categories`; the 22 sample ones are seeded from `CategoryService::NAMES`), Stock Movements (the read-only ledger `stock_movements`; section 15), Physical Counts. Forms validate (unique category and SKU, pack units other than the product's unit, no stock below zero, a finished count needs every product), save and write the audit trail |
| Customers & Billing | **On the database (phases 3 and 4).** Customers (table `customers`): add and edit (unique name whatever the capitals, owner approval) and the owner's credit-hold exception (`CustomerService`). Payments, corrections, voids and refunds (tables `customer_payments`, `customer_payment_corrections`, `customer_refunds`; `PaymentService`) and the owner's statement corrections (`statement_corrections`; `StatementService`). `Services/Billing/Ledger` replays receipts (the credit sales in `Services/Sales/SaleRecords`), payments and refunds by date; nothing stores which receipt a payment paid. Every save writes the audit trail. Rules in section 12 |
| Suppliers | **On the database** for profiles, agents (`suppliers`, `supplier_agents`) and quotes (`supplier_products`) (phase 1), and invoices and payments (`supplier_invoices`, `supplier_payments`) (phase 2): Supplier List, Accounts Payable. `Services/Suppliers/SupplierService` (profiles, payables and payments) and `SupplierCostService` (what each supplier sells, at what cost); products are Inventory's and costs come from Purchasing deliveries and quotes (section 15). Supplier, supplier-product and payment forms save and write the audit trail |
| Administration | **Users, Roles & Permissions, Audit Trail and Settings are on the database (phase 0; section 17)**; Backup & Restore is still sample data and answers with `pending()`. Records in `Services/Admin/*Service`. Shared: `js/pages/admin.js`; restores and deletes use the shared confirmation dialog with a reason and a typed word. Rules: users are never deleted; you cannot change your own role or deactivate yourself; the last active owner keeps the Owner role; the Owner role is not editable and owner-only permissions stay owner-only; audit entries have no edit or delete routes; a restore needs the word RESTORE and a reason; the newest good backup cannot be deleted |
| Sales | **On the database (phase 3):** New Sale (POS), Sales History, Receipt (release pending items, cancellation request and owner approval), Returns & Exchanges (list, new return from a receipt). Tables `sales`, `sale_items`, `sale_releases`, `sale_returns`, `sale_return_items`, read by `Services/Sales/SaleRecords` and `ReturnService`; `SaleService` and `ReturnService` save, move stock through `StockLedger` and write the audit trail; rules in section 13 |
| Purchasing | **On the database (phase 2):** Purchase Orders (list with status and supplier filters, new order with line items, details with ordered/received/rejected/outstanding, cancel), Receive Delivery (partial, rejected with reason, cost changes, invoice difference with reason), Supplier Returns (list, new return from a delivery, replacement received). Tables `purchase_orders`, `purchase_order_lines`, `deliveries`, `delivery_lines`, `supplier_returns`, `supplier_return_lines`, read by `Services/Purchasing/PurchaseRecords`; `PurchaseService` and `SupplierReturnService` work out statuses and save; rules in section 14 |
| Reports | Built (sample data): Overview and six report pages (Sales & Profit, Inventory, Purchasing, Suppliers, Receivables, Billing). Owns no records: `Services/Reports/ReportService` reads the owning modules' services; rules in section 16 |

Every module is built; there are no placeholder pages left. A new screen gets a controller route in
`routes/modules/<module>.php`; keep a screen's URL and route name once other pages link to it.

## 1. Development phases

| Phase | What happens | What changes |
|---|---|---|
| **1. Frontend first (done)** | All screens built as Blade views with sample data | `app/Services/*` return `Rows` objects; forms post to real routes that answer with `$this->pending()` |
| **2. Backend (current)** | PostgreSQL, one module at a time, in the [backend plan](https://claude.ai/artifact/EXZbdupjqBDMBHSVq5D5cY)'s order. Phase 0 (Foundation) is done: sign-in, users, roles enforced on every page and button, audit trail, settings, document numbers. Phase 1 (Inventory and Suppliers) is done: products, categories, the stock ledger, adjustments, counts, suppliers, agents and supplier costs. Phase 2 (Purchasing and Accounts Payable) is done: orders, deliveries, supplier invoices, returns and payments. Phase 3 (Sales) is done: trusted customers, credit holds and exceptions, sales, pending items, cancellations, returns and exchanges. Phase 4 (Billing) is done: customer payments, corrections and voids, advance refunds, month-end statements and the owner's statement corrections | Service method bodies switch to queries and keep their shapes; controllers swap `pending()` for the service's save and a real redirect (section 17) |

Views and controllers should **not** need rewriting in phase 2. That is why:

- Controllers never build data themselves. They call a **Service**.
- Services return objects (`$product->name`) and Collections (`$order->items->sum('total')`), the same shape Eloquent returns.
- Status values are **enums** (`App\Enums\*`), the same as Eloquent enum casts.

## 2. Folder map

```
app/
  Console/Commands/         artisan okaynauto:* tools (backup, generate-history, use-database, app-login, schema-doc)
  Enums/                    Role, PaymentType, BalanceStatus, StockStatus, MovementType, CountStatus, PaymentMethod, PaymentTerm, SupplierStatus, UserStatus, SignInResult, PermissionLevel, AuditEvent, BackupStatus, BackupType, SaleStatus, ItemCondition, ReturnResolution, PurchaseOrderStatus, RejectReason, SupplierReturnStatus (add your module's statuses here)
  Http/Controllers/<Module>/  one folder per module (Auth, Dashboard, Inventory, Purchasing, …)
  Http/Middleware/          PlainQueryValues (URL filters are plain text; registered in bootstrap/app.php)
  Services/<Module>/        business logic + data access (module services hold sample data for now; DashboardService only reads other modules' services)
  Support/                  Navigation (sidebar menu), Format (money/date), Pages (lists in pages), DocumentNumber
                            (SR-0154, PO-0062…), Period (date ranges), Csv (Excel downloads), Rows (database rows → objects for the views)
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
                            x-chart, x-filter-bar, x-money, x-empty-state, x-pagination, x-period-picker,
                            x-form.input/select/textarea
  views/<module>/<resource>/  index, create, edit, show, _form
database/
  migrations/, seeders/     the schema (tables, roles, triggers, functions, procedures) and the sample records
  demo/                     psql scripts that show each DBA feature (roles, triggers, procedures, 1M rows, indexes)
  backup/                   the full backup for submission (pg_dump), its roles and how to restore it
tests/
  Feature/<Module>/         each module's screens, rules and saves (Admin, Billing, Inventory, …)
  Feature/Database/         roles, triggers, read functions, write procedures, 1M-row generator, backup, HA
  Feature/*.php             rules that cover every screen (render, accessibility, input, paging, store hours)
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
- Write actions (`store`, `update`, `pay`, …) of modules not on the database yet return `$this->pending('route.name')`;
  wired modules call the service's save and redirect (section 17).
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
- **Every field has a name a screen reader can read**: a `<label for="id">` (the `x-form.*` components add it), or
  an `aria-label` where the design has no visible label (search boxes, table cells). Placeholder text is not a label.
  `AccessibilityAndInputTest` checks every screen.
- **Tables scroll inside their box** on small screens: use `<x-data-table>` or wrap a table in
  `<div class="table-responsive">`. Every screen fits a 390px phone and a 768px tablet.
- **Crafted input never breaks a page.** The `PlainQueryValues` middleware drops list values from the URL
  (`?q[]=x`), so filters are always plain text (only `?product[]=` is a list on purpose; add any other to
  `PlainQueryValues::LISTS`). A text rule with a custom check starts with `'bail'`, so the check never sees a list.
  `AccessibilityAndInputTest` sends such input to every screen.
- Never hard-code the store name or currency. Use `config('okaynauto.*')`.
- List pages show three states: records, empty (with a next step) and a loading error. In phase 1 the Suppliers
  pages and the Administration lists accept `?preview=empty|error` (the "Preview state" menu, `partials/preview-states.blade.php`; the error panel is `partials/load-error.blade.php`)
  so reviewers can see them; remove it in phase 2.
- **Long lists come in pages** of `config('okaynauto.per_page')` (15). The controller passes
  `App\Support\Pages::of($rows)` and the view ends the card with `<x-pagination :items="$rows" noun="sale" />`
  ("Showing 16–30 of 42 sales", previous / numbers / next). Page links keep every filter in the URL; a page past the
  end shows the last page. Stat cards and totals rows count **every** page, so pass the full list too (`$allSales`)
  and add ", all pages" to the totals label when there is more than one page. Paged today: Sales History, Audit
  Trail, Stock Movements, Customer Payments, Accounts Payable. In phase 2, use `->paginate(...)->withQueryString()`.
- **Document numbers** (SR-0154, RT-0012, PO-0062, DR-0031, SRN-0004, ADJ-0009, SOA-004-…) are built with
  `App\Support\DocumentNumber::make('DR', 31)` and read back with `DocumentNumber::id('DR-0031')`; never pad numbers
  by hand (`ComponentRenderTest` checks).
- **Periods.** A screen with figures for a date range puts `<x-period-picker :period="$period" />` in its page
  header, with `$period = App\Support\Period::fromRequest($request)` in the controller (`?period=today|week|month`,
  or `custom` with `from` and `to`). "This week" starts on Monday; "this week" and "this month" run up to today.
  Bad or missing dates fall back to the default period, dates in the wrong order are swapped, and a custom range is
  at most 366 days. The picker is hidden on paper, so write `$period->name()` and `$period->dates()`
  ("Dec 1 – Dec 7, 2026") on the page. The dashboard and Reports use it (Reports default to this month: `Period::fromRequest($request, 'month')`).
- **CSV downloads** (for Excel) go through `App\Support\Csv::download('audit-trail', $headings, $rows)`: UTF-8 with a
  BOM so ₱ shows, quotes and line breaks handled, the file named `<name>-<date>.csv`, and a cell starting with
  `= + - @` saved as text, never as a formula. Give amounts as plain numbers (1234.5) and dates as `Y-m-d H:i`. The
  export link keeps the list's filters and exports every row, not just the page. Audit Trail is the example.
- **PDF** is the browser's own "Save as PDF" in the print dialog; there is no PDF package. Label the print button
  "Print / PDF".
- **One confirmation dialog.** Destructive or important actions are confirmed in `partials/confirm-modal.blade.php`
  (in the layout of every page; script `js/components/confirm-dialog.js`). Never use the browser's own
  `window.confirm` and never add a page's own copy of the dialog (`ComponentRenderTest` checks both). Three ways in:
  - a button that posts to its own action: `data-confirm-action`, `-method`, `-title`, `-message`, `-button`,
    `-variant`; `data-confirm-reason` asks for a reason (voiding always does), `data-confirm-phrase="RESTORE"` asks
    for a typed word;
  - a form, or one of its submit buttons, that must be confirmed first: `data-confirm="message"` with optional
    `data-confirm-title`, `-button`, `-variant`; the dialog then sends that form with the button pressed;
  - a page script: `await askConfirm({ title, message, button, variant })` (true when confirmed).
- A form inside a modal posts a hidden `_modal` field, and the page has `<div hidden data-reopen-modal="{{ old('_modal') }}"></div>`: the global `js/components/reopen-modal.js` then reopens that modal on errors (the confirmation dialog reopens itself for the same action). Tabs with `data-hash-tabs` remember the open tab in the URL (`js/components/hash-tabs.js`). Build HTML from text with `escapeHtml()` from `js/utils/format.js`, or use `textContent`.
- Cost and profit figures are owner-only: wrap them in `@can('inventory_costs') … @endcan` (section 7).

## 7. Sidebar and roles

The menu is defined once in `App\Support\Navigation`. To add a screen: add the route, then add a child entry with
`label`, `route` and `active` pattern. Who sees a link is decided by its route's permission, never by a list in the menu.

**Roles are enforced (phase 0).** The permissions are `RoleService::catalog()` (the Roles & Permissions screen); the
owner sets each one to Allowed, Owner approval or No access for the Cashier and Inventory/Billing roles, and the change
applies on each user's next click. The Owner passes every check; owner-only (locked) permissions are No access for
everyone else, whatever is stored.

- **Every module route names its permission**: `->middleware('can:inventory_view')` (on a route or a group in
  `routes/modules/*.php`). A role without it gets the "You don't have access to this page" page (`errors/403.blade.php`,
  status 403), for pages and for form posts alike. Each permission is a gate (`AppServiceProvider`): it passes at
  Allowed or Owner approval. Two extra gates: `purchasing_view` (purchase orders, read by whoever orders or receives)
  and `approve` (approving or rejecting a request, such as a sale cancellation: the owner only).
- **Links and buttons**: wrap a link or button to another page or action in `@canopen('route.name') … @endcanopen`
  (`App\Support\Access::route()` reads the route's `can:` middleware, so the button and the page always agree). A link in
  running text keeps its words for others: `@canopen('x')<a …>words</a>@else<span>words</span>@endcanopen`.
- **Cost and profit** (product cost, markup, margin, stock value at cost, a sale's cost and profit, count variance
  values) sit in `@can('inventory_costs') … @endcan`; in Reports, columns, stats and chart lines marked `owner` are left
  out by `ReportController` without `reports_profit`, so the CSV never has them either. Purchasing documents (order
  and delivery costs, supplier prices, payables) are shown to whoever may open those pages.
- **"Owner approval"** lets the role start the action; the module then asks `$user->needsApproval('sales_discount')`
  and holds the action for the owner (built with each module's backend phase). `$user->permission($key)` gives the level.
- Who may create purchase orders is still open with the client: `purchasing_orders` starts at No access for both roles,
  so only the owner orders until the owner changes that one level.
- A deactivated or locked account is signed out on its next click (`EnsureAccountActive`).
- Test a rule as the sample users: `$this->actingAs($this->user('maricel'))` (cashier), `'ana.reyes'` (Inventory/Billing);
  `RoleEnforcementTest` has the examples.

**Sign-in is real.** Every route except `/login` needs a signed-in account (`routes/web.php`). `UserService::signIn()`
looks the username up (any case, spaces trimmed), checks the hashed password, records the attempt in
`sign_in_attempts` and returns a `SignInResult`; the page shows `SignInResult::message()`. A wrong username and a
wrong password get the same words, so the page never confirms that a username exists. Wrong passwords in a row count
up to Settings > Security's limit (5), then the account locks until the owner unlocks it or sets a temporary password.
A temporary password must be replaced at `/account/password` before any other page opens (`RequirePasswordChange`).
The views get the signed-in account as `$currentUser` (a `User` model: `name`, `username`, `role`).

## 8. Styling

- Bootstrap 5.3 utilities first. Add custom SCSS only when utilities aren't enough.
- Brand colours live in `resources/scss/abstracts/_variables.scss` (also exposed as `--ona-*` CSS variables).
- **The look: iOS feel in the OkayNAuto navy.** White, rounded (16px), borderless cards on a light grey page
  (`$ona-page` #f1f5f9), like grouped lists on an iPhone; a flat navy sidebar whose open module has a cyan left
  edge; a frosted white top bar; large bold page titles (32px); quiet sentence-case table headers with hairlines
  (`$ona-hairline`); pill badges and navy pill status filters. The font is Inter (`@fontsource-variable/inter`,
  bundled, works offline); Apple devices use their own San Francisco first.
  - **Choices of one (2–4 options)** are a segmented control: `<div class="btn-group ona-segmented" role="group"
    aria-label="…">` with plain `btn` links marked `active`, or `btn-check` radios with `<label class="btn">`. Add
    `w-100` for equal segments. Used by the period picker, the report "By day/week/month" and the POS payment type.
    Keep coloured outline buttons where the colour means something (role permissions).
  - **Stat cards** (`<x-stat-card>`) show a small solid icon square in the variant's colour beside the label,
    then a large figure. Variants: primary, success, warning, danger, info, secondary.
  - **Automotive touches.** The dashboard opens with a navy "instrument cluster" (`pages/_dashboard.scss`): the
    period's net sales, a speedometer (`<x-gauge :percent label>`, label required, it is what screen readers
    hear; the figure is `DashboardService::pace()`, the last chart day against the best day) and app-style
    shortcuts. `<x-car-art>` is our own car line drawing (decorative, hidden from screen readers), used there and
    on the login page. On paper the panel prints as plain dark text.
  - **Icon tiles** (`components/_tiles.scss`): `<span class="ona-tile ona-tile--blue">` (add `ona-tile--sm` for
    28px), a white icon on a rounded gradient square like an iOS app icon. Tints: blue, green, orange, indigo, teal,
    purple, pink, gray. Each sidebar module has one (`'tint'` in `App\Support\Navigation`).
  - Line charts with `'fill' => true` get a soft gradient under the line (`js/components/charts.js`).
  - Don't add card shadows or borders, uppercase table headers or new accent colours.
- **Only Statements of Account and reports have a Print button** (the client's rule: "printable SOAs and reports
  only"). Don't add one to receipts, orders, deliveries, returns, payments, users or the audit trail. Print styles
  are in `resources/scss/_print.scss`; use `d-print-none` to hide extras. Paper never shows buttons, page links or
  filter bars, and any page can still be printed with Ctrl+P, so tabs and Actions columns keep `d-print-none`.
  **Tables fit the paper** (A4 or letter, portrait): in print, tables never scroll or clip; type is 8.5pt, cells are
  tighter, and headings and words wrap. Amounts (`ona-num`) and anything marked `text-nowrap` (dates, times,
  references such as INV-D-0552) stay on one line, so mark such cells `text-nowrap`. Avatars are hidden on paper.
  A new wide table: check it fits at A4 width (about 718px with print styles) before adding columns.
- **Readable colours (WCAG AA, 4.5:1).** Cards, tables, pop-ups and inputs are white (`$body-bg: #fff`); the page
  behind them is `$ona-page`. Grey text is `text-secondary` (#5c636a) or `$ona-muted` (#556171), links the body text colour #0f172a, red `$danger` #c82333,
  all 4.5:1 or better on both. Green, yellow and cyan are for fills (badges, icons, solid buttons): as text,
  `.text-success/-warning/-info` and outlined buttons use the darker `--bs-*-text-emphasis` shade
  (`base/_base.scss`). Never set a light colour as text. `AccessibilityAndInputTest` works the ratios out from
  `_variables.scss`; pick colours that keep it passing.
- **Links look like small buttons.** No blue and no underline anywhere (`$link-color` is the text colour,
  `$link-decoration: none`). On the page (`.ona-content`) a plain `<a>` (no class), an `<a class="small">` and a
  `.btn-link` are drawn as a light grey button that darkens on hover (`base/_base.scss`); paper prints them as text.
  Give a link its own class only if it must look different; don't add `px-0`/`p-0` to a `.btn-link`. `$ona-blue-strong` (#0a58ca) is kept for solid icon fills.

## 9. JavaScript

- No inline `onclick` handlers except `window.print()`. Use `data-*` hooks and a module in `js/components` or `js/pages`.
- Charts: use `<x-chart label="…">`. Chart.js is lazy-loaded only on pages that have a chart. `label` is required:
  give it the card title. A canvas has no text, so the component reads the figures out in words
  (`App\Support\ChartSummary`: total, highest and lowest per series; each share of a doughnut) in the canvas's
  `aria-label`. The accessibility test fails for a chart without one.
- Format money in JS with `formatPeso()` from `js/utils/format.js`.
- Loading screen (`partials/page-loader`, `js/components/page-loader.js`): covers the page until its assets load, and
  again when a link or form opens another page. Downloads, exports (`/export`, `/download`), new tabs and submits a
  script cancels are skipped; add `data-no-loader` to any other link or form that does not leave the page.

## 10. Code style and checks

- PHP: PSR-12 via Laravel Pint. Run `vendor/bin/pint` before committing.
- Security updates: run `composer audit` and `npm audit` now and then, and always before installing at the store.
  Fix an advisory with the smallest update that does it (`composer update laravel/framework`, not
  `--with-dependencies`, which can jump other packages a major version), then run the tests and the build.
- Editor: `.editorconfig` (4 spaces for PHP/Blade, 2 for JS/SCSS/JSON/YAML).
- Tests: `php artisan test`. Add every new GET screen to `tests/Feature/PageRenderTest.php` and to the screen list in
  `AccessibilityAndInputTest`; a change to a component needs its check in `tests/Feature/ComponentRenderTest.php`.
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
- **Sales figures come from one place**: `App\Services\Sales\SalesFigures`. `between($from, $to)` gives the number of
  sales, gross (line totals), discounts, refunds, **net = gross − discounts − refunds** (the headline figure), cost,
  profit and margin; `daily($from, $to)` gives net sales per day (per month past 62 days) for charts. Cancelled sales
  do not count; a refund counts on the day of the return. Cost uses each sale line's stored `unit_cost` (kept in
  `SaleRecords`, never derived from today's cost); a returned item put back in stock takes its cost back out, an
  exchange replacement adds its cost, and a damaged refunded item stays in cost. The dashboard reads it, and Reports
  must too: never add up sales again in another service (`SalesFiguresTest` checks they agree).
- **Adding a product** uses the same form as editing (`inventory/products/_form`). It starts at
  `config('okaynauto.default_markup')` and asks for the stock on hand once; after that, stock changes only through
  Stock movements, deliveries, sales, returns and counts.
- **Unit conversions** are packs a product also comes in (`$product->conversions`: up to three of `unit` and
  `quantity`, e.g. 1 box = 12 bottles). Stock, prices and costs always stay in the product's own unit; packs only
  help counting. Show a quantity in packs with `ProductService::inPacks($product, 30)` ("7 boxes + 2 pieces"), as the
  product page and the Receive delivery screen do. A pack needs a unit other than the product's, used once, holding
  at least 2; blank rows are ignored.

## 12. Customer credit and billing

- Only owner-approved (trusted) customers can buy on credit, with **no credit limit** (the client's rule). Walk-in
  customers are not added as customers: they pay the full amount at the time of sale.
- **Billing is monthly.** Every credit sale a customer makes in a month goes on that month's Statement of Account,
  which is printed and handed to the customer in person after the month ends. Payment is due
  `okaynauto.billing_due_days` (7) days after the month ends (November's SOA is due Dec 7), the same for every
  customer (`Ledger::dueDate()`). A receipt is not overdue before that, however early in the month it was made.
- A customer with any overdue receipt is on **credit hold** (Settings → Billing → "Automatic credit hold", on by default):
  new credit sales are blocked unless the owner allows an exception (`POST billing/customers/{customer}/credit-exception`).
  The exception is good for **one** credit sale: that sale uses it up (`customers.credit_exception_*` cleared) and the
  next one is blocked again. A customer added by staff records who confirmed the owner's approval (`approved_by` empty).
- A payment is applied to the customer's **oldest unpaid receipts first** (`Ledger::allocate()`). A partial payment
  leaves the rest of that receipt unpaid. Whatever is left after every receipt is paid is an **advance**, kept as credit,
  and it pays the customer's next credit sales by itself (a sale on or after the payment's date uses it first).
- **Allocations are worked out, not stored.** `Ledger::ledger()` replays each customer's events day by day: receipts
  (using any advance), then payments (oldest receipt first), then refunds (out of the advance). Correcting or voiding a
  payment therefore re-applies every later payment by itself. The replay is memoized per request (`scoped`); a write
  calls `Ledger::refresh()` when it ends, rolled back or not (`PaymentService::transaction()`).
- **Corrections keep a trail.** A customer payment can be corrected or voided (`PUT billing/payments/{payment}`,
  `POST billing/payments/{payment}/void`) and an advance refunded (`POST billing/customers/{customer}/refunds`),
  each with a reason. A correction keeps the old amount, method and check number in `customer_payment_corrections`;
  a voided payment stays listed, marked voided, and counts for nothing (voided is final). A refund cannot be more than
  the advance, and a correction or void that would take back money already refunded is refused. Roles at "Owner
  approval" for `billing_payment_correct` (Inventory/Billing by default) tick "The owner approved this"
  (`owner_approved`, checked by `PaymentController::ensureOwnerApproved()`); cashiers have no access. Only the owner
  corrects an issued final SOA (`POST billing/statements/{customer}/corrections`): the correction is printed on that
  month's final statement under "Corrections to this statement"; to fix a wrong sale or payment, correct that record instead.
- Two modals on one page that share a field name (`reason`) pass `modal="..."` to `x-form.input`, so only the
  submitted one shows its old value and error.
  A final SOA shows its issue date (the day after the month ends) and how to pay (cash or check).
- **How money moves (`PaymentMethod`): cash and checks only, no bank transfer.** A walk-in customer pays a sale in
  cash at the counter. A trusted customer pays their balance, or pays ahead (an advance), by cash or check. The owner
  pays suppliers by **check only** (`PaymentMethod::forSuppliers()`). A check always needs its number.
- Aging buckets by days past due: Current, 1–30, 31–60, 60+ (`CustomerService::AGING_BUCKETS`).
- Statements of Account: **final** is the monthly bill: one completed calendar month, with a "Please pay by" date.
  **As-of** runs from the start of a month to a chosen day, as a balance check only (not a bill). Both show previous
  balance, charges, payments, running balance, unpaid receipts and aging.
- **Unpaid months roll into the next SOA.** A statement starts at the oldest month with a receipt still overdue at
  its closing date, so October (due Nov 7) left unpaid when November closes gives an **October – November** SOA
  listing every transaction of both months (`StatementService::coverage()`). A month not yet due is not rolled in.
- The dashboard's receivables card and aging chart read `CustomerService`, so they always match Billing.
- Due dates, aging, the dashboard date and the date fields of new records (payment, delivery and expected dates) all use `today()` (section 17). The tests pin `today()` to Dec 7, 2026, the day the sample records are written around (`Tests\TestCase::TODAY`).

## 13. Sales, pending items and returns

- **Cash or credit.** A cash sale needs the amount received (at least the total) and shows the change. A credit sale
  needs a trusted customer, is refused for a customer on credit hold (until the owner allows an exception) and
  has no credit limit. Walk-in customers pay the full total at the counter.
- **Every credit sale is a Billing receipt.** The stored sales are in `SaleRecords`; `SaleService` and Billing's `Ledger`
  (`SaleRecords::creditSales()`) both read them, so a receipt always has the sale's number, customer, date, total and
  products, and goes on that month's SOA. Never type receipts in Billing. A sale whose cancellation was approved is
  not a receipt. `SaleRecords` depends only on Inventory, because Sales reads Billing for credit holds.
- **Discounts** are an amount off the whole sale with a reason; cashiers need the owner's approval
  (Roles & Permissions: "Give discounts"): the owner approves at the counter and the cashier ticks "The owner approved
  this discount" (saved with no approver id; the receipt says "approved by the owner, at the counter"). The owner's own
  discount is approved by the owner.
- **The sale locks stock.** `SaleService::create()` locks the product rows (`StockLedger::lock`, SELECT … FOR UPDATE)
  and reads price, cost and stock under the lock: when two cashiers sell the last item, the first gets it and the
  second sale goes through with it pending. Price and cost are stored on each `sale_items` line at that moment.
- **Pending items.** When stock is short the sale still goes through: the customer pays for everything, what is on hand
  is released now and the rest is pending (status "Pending items"). The receipt page releases pending items when stock
  arrives, never more than is pending and in stock. Each hand-over is a `sale_releases` row and a stock-out on the
  sale's number, and shows in the receipt's history.
- **Sales are never deleted.** A cashier requests a cancellation with a reason; the owner approves (released items go back
  to stock; a credit sale's charge leaves the customer's account) or rejects it with a reason. Cancelled sales stay in
  the history but do not count in totals. A cancellation the owner rejected cannot be asked again, and a sale with
  returns cannot be cancelled: return the rest instead. While a cancellation waits, the sale takes no returns or releases.
- **Returns and exchanges** start from the receipt, within `okaynauto.return_days` (7) days; later returns need the
  owner's approval. Only released items not yet returned can come back. A refund pays the price stored on the sale line
  (cash, or credited to the account for a credit sale: `SaleRecords::creditSales()` takes it off the receipt). An
  exchange gives the same item from stock. Only items marked **sellable** go back into stock; **damaged** ones are set aside.
- Sales History's "Receipts today" is the day's receipt totals (after discounts, before refunds), from `SaleService`.
  "Net sales" (after refunds) appears only on the dashboard and in Reports, from `SalesFigures`: keep the two names
  apart. The dashboard's "Recent transactions" read `SaleService`, so they always match the sales history.
- Sample data agrees across modules: every Sales entry in the audit trail and in a user's activity names a real sale or
  return, and every sale's cashier had an active, unlocked account at the time (`SalesRulesTest` checks both).
- **The dashboard owns no records.** Net sales, the sales chart and best sellers read `SalesFigures` for the picked
  period (best sellers are the top five of the Sales & Profit report's "Products sold"); recent transactions read `SaleService`; receivables read
  `CustomerService`; supplier payments due read `SupplierService`; recent deliveries read `PurchaseService`; low stock reads
  `ProductService`. A new dashboard card must read the owning module's service, never its own list (`DashboardRulesTest`).
- **The audit trail matches the modules.** Billing payment entries (OR-) match Ledger payments (date, amount, who recorded
  them), statement entries name real SOA numbers, and Inventory adjustment and count entries (ADJ-, PC-) match Inventory's
  records. Everyone named in Inventory has a user account (`AuditTrailRulesTest`).

## 14. Purchasing, deliveries and supplier returns

- **Numbers:** purchase orders `PO-0000`, deliveries `DR-0000`, supplier returns `SRN-0000`, supplier payments `PAY-0000`.
  Each table's id is its number (PO-0062 is `purchase_orders.id` 62), taken from `DocumentNumber::next()` when saving;
  the forms preview the next one with `nextOrderNumber()`/`nextDeliveryNumber()`/`nextNumber()` (`DocumentNumber::peek()`).
  A supplier invoice's id is its Accounts Payable id (`/suppliers/payables/{id}`), not a document number.
- **The owner creates and cancels purchase orders.** An order is for one active supplier; each product appears once, with
  a quantity and the supplier's unit cost (starting at the product's current cost). The dashboard's low-stock card opens
  a new order with those products (`?product[]=`); a supplier page opens one for that supplier (`?supplier=`).
- **Outstanding = ordered − accepted − rejected.** Rejected items count as delivered on the order: they are not stocked
  and not billed; if still needed, they go on a new order. Cancelling an order with no deliveries makes it "Cancelled";
  cancelling the rest of a part-delivered order makes it "Closed short".
- **Receiving a delivery** is against one open order. For each line enter accepted and rejected (with a reason: damaged,
  wrong item, expired), never more than is outstanding. Only accepted items go into stock (Inventory "Delivery"
  movement). `PurchaseService::receiveDelivery()` locks the order, checks what is outstanding again, and in one
  transaction saves the delivery, its lines and its supplier invoice, posts the stock-ins through `StockLedger`, and gives
  each product delivered at a new cost that cost (`ProductService::changeCost()`, with a price-history entry).
- **Every delivery is one supplier invoice in Accounts Payable.** The stored orders and deliveries are in
  `PurchaseRecords` (no dependencies); Accounts Payable builds each invoice from `PurchaseRecords::invoices()` (invoice
  number, PO, delivery, date, amount) and works out the due date from the supplier's payment term. `SupplierService`
  keeps only the payments on each invoice; never type an invoice there. The invoice total may differ from the accepted goods (delivery charge, rounding,
  discount) only with a reason in `adjustment_note`. An invoice number the same supplier already used is refused
  (unique per supplier, any case; two suppliers may both have an INV-0001).
- **Balance = invoice amount − posted payments − credits from supplier returns.** `SupplierService::recordPayment()`
  locks the invoice so two people cannot pay more than the balance; `voidPayment()` keeps the payment, marked voided with
  who, when and why, and the amount is owed again. Payments are never deleted.
- **Supplier terms are 30, 60, 90 or 120 days** (`PaymentTerm`), set once on each supplier. Every purchase from that
  supplier takes its term, and each invoice is due that many days after the delivery. Nothing is paid on delivery:
  the supplier's agent comes to the store and the owner hands over a **check** (never cash or a transfer), recorded in Accounts Payable
  with its check number (`PaymentMethod::forSuppliers()`).
- **A changed unit cost on delivery** updates the product's cost (and price, by its markup) from that delivery on.
  DR-0031 (Dec 6, 11:30) brought Bayview's new price list; earlier deliveries are at the old costs.
- **Supplier returns** start from a delivery: only accepted items not yet returned and still in stock can go back
  (Inventory "Supplier return" movement). The supplier either **replaces** them ("Awaiting replacement" until marked
  "Replacement received", which puts them back in stock as a "Supplier replacement" movement) or **credits** them against
  the invoice, which lowers its balance. A credit cannot be more than is still owed on that invoice (ask for a
  replacement instead). Each return line keeps the delivery's unit cost.
- Suppliers' purchase history and invoice pages, and the dashboard's recent deliveries, read `PurchaseService`.
  `PurchasingRulesTest` checks that deliveries match payables, stock movements and costs; `AuditTrailRulesTest` checks
  the PO-, DR- and SRN- audit entries.

## 15. One product list, stock that adds up

- **Inventory owns the products.** Every module uses `ProductService` ids, names and SKUs; no module keeps its own
  product list. Suppliers' products and the product page's supplier costs show, per supplier, the unit cost on its **latest delivery**
  (Purchasing) with that date as "Last purchased", or its latest **quote** (`SupplierCostService::quoteRows()`) when that is
  newer or nothing was delivered yet. A new purchase order takes only products the chosen supplier sells (its
  deliveries and quotes, `SupplierCostService::costsBySupplier()`; the form hides the rest and the save refuses them)
  and starts each line at that supplier's cost. Its expected delivery is not chosen: it is one week after ordering
  (`PurchaseService::expectedDelivery()`, `DELIVERY_DAYS = 7`).
- **Stock changes only through the ledger.** `stock_movements` has one row per stock change and a trigger refuses any
  UPDATE or DELETE; `products.stock` has a CHECK (>= 0). Inserting the row is enough: the `stock_movement_apply`
  trigger changes `products.stock`, refuses to go below zero, fills in a missing unit cost and raises or resolves the
  product's `stock_alerts` row (low-stock level from Settings > Inventory). A seeder or generator that loads history
  for stock that is already counted turns that trigger off meanwhile (`ALTER TABLE ... DISABLE TRIGGER`, owner only).
  Every change goes through `App\Services\Inventory\StockLedger`
  inside the caller's transaction: `StockLedger::post($productId, MovementType::…, $source, $reference, $quantity, $notes)`
  locks the product row, adds the movement, updates the stock and refuses (ValidationException) anything below zero;
  `StockLedger::lock($ids)` locks several products in id order first. Inventory posts new products' opening stock
  ("Opening stock", ADJ-), adjustments (ADJ-) and finished counts' variances ("Physical count", PC-). Purchasing posts
  accepted deliveries (DR-), supplier returns and replacements (SRN-). Sales posts released items and later releases
  ("Sale", SR-), approved cancellations ("Sale cancelled", SR-), sellable returns ("Sales return", RT-) and exchanges
  ("Exchange", RT-). For the seeded records, `StockMovementSeeder` copies the seeded sales, returns, deliveries and
  supplier returns since `StockMovementService::FROM` (Dec 1) into the ledger. The Stock Movements form records an adjustment only (a non-zero change with a reason).
- **The numbers add up.** A product's stock now = its quantity on Dec 1 + every movement since, never below zero on the
  way. A count sheet's "recorded" quantity is the stock when the count started (in progress) or was completed. An item
  is left pending only when everything on hand was released. When you change sample sales, deliveries or returns,
  update the stock in `InventorySeeder` and the count sheets to match; `StockRulesTest` names what is off.
- **Services depend one way:** `ProductService` → `SupplierService` → `PurchaseService` → `SupplierCostService`.
  `SupplierService` never calls `PurchaseService`; where a Suppliers page needs purchases (supplier history, the
  invoice's order and delivery), its controller adds them from `PurchaseService` (`PurchasingRulesTest` checks this).
  Stored records that two modules share live in a class with no dependencies that both read: `SaleRecords` (Sales
  and Billing receipts) and `PurchaseRecords` (Purchasing and Accounts Payable).
- **One setting, one place.** The low-stock level is `config('okaynauto.low_stock_level')`, read only through
  `StockStatus::isLow()` (dashboard, product badges, the purchase order's low-stock shortcut, Settings' default). The
  return period is `config('okaynauto.return_days')` (return rules, receipts, Settings' receipt message).
  The starting markup for new products is `config('okaynauto.default_markup')` (the Add product form); Settings shows
  the same value.

## 16. Reports

- **Reports own no records.** `App\Services\Reports\ReportService` builds every report from the services of the
  modules that own the data (Sales, Inventory, Purchasing, Suppliers, Customers & Billing), like the dashboard. Sales
  numbers come only from `SalesFigures` (`between`, `breakdown` by day/week/month, `byProduct`, `byPaymentType`);
  never add up sales in a report. `ReportsTest` checks every report against its module.
- **One report shape.** A table is an `App\Services\Reports\Report`: columns (`Report::column('Qty', 'int')`; types
  text, code (references and SKUs, never split across lines), int, money, percent, date, datetime; `owner: true`
  for cost and profit), rows (arrays by column key, plus
  `_link` for the first column), totals and a note. `reports/_report.blade.php` shows it, and
  `ReportController@export` downloads the same rows and totals as CSV (`?report=<key>`), so screen, paper and Excel
  always agree. Amounts in the CSV are plain numbers; enums are their labels.
- **Pages.** `/reports` is the overview; `/reports/{category}` is one page per entry in `ReportService::CATEGORIES`
  (title, icon, about, and `period`: `range` uses the period picker, `month` a month-end select from Statements of
  Account, `none` is "as of today"). To add a report, add a `Report` to its category method; to add a category, add it
  to `CATEGORIES` and `page()`: the route, sidebar and overview pick it up.
- **Dates.** Ranges default to this month. Tables that are a present state (current stock, balances, aging, unpaid
  invoices) say "as of today" in their title and ignore the dates. Sales group by day up to 31 days, by week up to
  92, by month after that, unless `?by=day|week|month` is picked; a week runs Monday to Sunday, cut to the range
  (labelled by the days it covers, e.g. "Dec 1 – Dec 6"). By day, the table leaves out days with no sales and no
  refunds and says how many; the chart and the totals keep every day.
- **Print / PDF** prints the whole page with the store name on top (tabs, pickers and buttons are hidden). Every table
  has its own Export CSV, named `<category>-<report>-<dates>.csv`.
- Cost, profit, stock value and margin are owner-only (`owner` columns and stats); hide them from other roles in phase 2.

## 17. Backend pattern (phase 0, copy it in every module)

- **Tables** are created by migrations in `database/migrations`; the sample records move into seeders in
  `database/seeders` (called from `DatabaseSeeder`). Seed fixed ids, then call `DatabaseSeeder::syncIdSequence('table')`
  so the next new row gets a new id. Money columns are `numeric(12,2)`, never floats.
- **Services own the data.** A service reads with the query builder (or a model) and returns plain objects in the shape
  the views already use (dates as `"Y-m-d H:i"` through `UserService::time()`, statuses as enums). Every change is a
  service method that runs in `DB::transaction()`, locks the rows it changes (`Lock::rows()` / `Lock::row()`),
  saves through a stored procedure (`Procedure::call()`, below) and writes the audit trail. Controllers validate, call the method, and redirect with the success message; no `pending()`.
- **Database roles (least privilege).** The website signs in as `okaynauto_web` (connection `pgsql`), never as the
  owner of the tables (`pgsql_owner`: migrations, seeders and the tests' database setup only). `UseDatabaseRole` runs
  each request as the signed-in user's role (`okn_owner`, `okn_cashier`, `okn_inventory_billing`; guests stay on
  `okn_app`). The website cannot create, alter, drop or truncate anything, and `audit_logs`, `stock_movements` and
  `sign_in_attempts` are append-only for it. A new table gets the website's privileges automatically (default
  privileges); a new function or procedure gets none until its migration GRANTs EXECUTE to the roles that need it.
- **Every write is a stored procedure** (`2026_12_15_000500_create_write_procedures.php`). The website's roles
  can only SELECT from the tables: INSERT, UPDATE and DELETE go through procedures such as `sale_add`,
  `customer_payment_add` or `user_change`, called as `Procedure::call('category_add', ['actor' => auth()->id(),
  'name' => $name], 'name')` (named arguments, `p_` added; arrays go in as JSON; INOUT arguments come back as
  `->p_id`, `->p_number`). Each procedure is SECURITY DEFINER with `search_path = public, pg_temp`, checks its
  input and the acting user (`okn_actor()`), and refuses with `okn_fail('message', 'field')` (SQLSTATE `OKN01`, the
  form field in HINT); unique violations are caught and answered in words. `Procedure::call()` turns a refusal, or a
  trigger's check_violation, into a `ValidationException`, so the form shows it under that field (or the third
  argument). The procedure runs inside the service's transaction, so a refusal undoes everything the save did.
  PHP still decides the document number, the locks and the audit text. **Locks:** `SELECT … FOR UPDATE` needs the
  UPDATE privilege, which the website no longer has, so lock with `Lock::rows('products', $ids)` (`null` = the
  whole table) or `Lock::row('sales', $id)` (locks, then reads); never `lockForUpdate()`. A new write is a new
  procedure: REVOKE EXECUTE FROM PUBLIC and GRANT it only to the roles whose job it is (`routines()` in that
  migration: owner-only ones such as `user_unlock`, `setting_save`, `product_add`, `sale_cancel_decide`).
- **Backups** (`BackupService`, `…000600_create_backup_procedures.php`): `pg_dump` / `pg_restore` run with
  `Process` as the owner login (`pgsql_owner`), the password in `PGPASSWORD`, never on the command line. This is the
  one exception to "the website never uses the owner login": a restore must drop and recreate the owner's tables. Only
  one backup or restore runs at a time (`Cache::lock`). Tests fake `pg_restore --clean` (it would wait on the test's
  own transaction) and run `pg_dump` for real into a temporary folder.
- **High availability** (docs/HIGH-AVAILABILITY.md): laptop B is a streaming standby; schema changes (migrations)
  reach it by themselves. `replication_status()` (owner and read-only roles) feeds the Standby card on Backup &
  Restore. Never write code that assumes `DB_HOST` is this computer: after a failover it is laptop B
  (`php artisan okaynauto:use-database`).
- **Generated history.** `generate_sales_history()` (owner only; `php artisan okaynauto:generate-history`) adds
  1,000,000 receipts with ids from 1,000,001; credit sales among them stop before Jul 2026 and are all paid, and
  stock is not changed. A screen or report must never load all sales into PHP: page, filter and total in SQL.
- **Reading sales: stored functions** (`2026_12_15_000400_create_read_functions.php`). `search_sales()` gives one page
  of sale ids for the Sales History filters and `search_sales_totals()` its count and totals row
  (`SaleService::page()`, a real `LengthAwarePaginator`); `sales_figures()`, `sales_by_product()` and
  `sales_by_payment_type()` add up a date range for the dashboard and reports (`SalesFigures`);
  `pending_and_cancellations()` the waiting work; `credit_receipts()` Billing's receipts (`SaleRecords::creditSales()`).
  `SaleRecords::rows($ids)` loads only the sales asked for. `SaleService::list()` still returns every match: use it
  only with filters that keep the list small (tests, a day). A new function GRANTs EXECUTE to `okn_app` and
  `okn_readonly` and REVOKEs it from PUBLIC.
- **Sale totals on the sale** (`2026_12_15_000250_add_sale_totals.php`): `sales.item_count`, `subtotal` (before the
  discount) and `cost` are kept equal to the sale's lines by the trigger `sale_items_totals`; never write them
  yourself. A bulk load that turns the triggers off must fill them in (the generator does).
- **Indexes for the history**: `sales (sold_at DESC, id DESC)` for the newest page, partial indexes for credit sales,
  waiting cancellations and pending lines, and `sale_items (sale_id) INCLUDE (…)` for reading lines.
  `database/demo/index-timings.sql` shows each query with and without its index.
- **Triggers** (`2026_12_15_000200_create_triggers.php`, `…000250_add_sale_totals.php`): stock and low-stock alerts (section 15); payment, sale and
  delivery dates cannot be in the future, and a voided payment or an approved cancellation cannot be changed, even by
  the owner in pgAdmin; a change made directly in the database (not by `okaynauto_web`) to a monitored table is added
  to the audit trail as module "Database", event security, with the changed fields. Seeders set
  `okaynauto.maintenance = on` so sample data is not reported. Trigger functions are SECURITY DEFINER with a fixed
  `search_path` and nobody may call them directly.
- **The audit trail** is written only through `AuditLogService::record($module, AuditEvent::Updated, $action,
  $reference, $description, $changes, $reason)`: the signed-in user, time, IP address and device are added for you.
  `$changes` is a list of `['field' => …, 'old' => …, 'new' => …]` in words people read ("Cashier / Sales", "Yes").
  Record only real changes. A database trigger refuses any UPDATE or DELETE on `audit_logs`.
- **Document numbers** for new records come from `DocumentNumber::next('SR')` inside the saving transaction:
  never `MAX(id) + 1`. The counters (`document_sequences`) continue after the sample numbers, and a failed save gives
  its number back.
- **Settings** are read through `SettingService::value('security', 'max_failed_attempts')`. Saved values are copied into
  the config at the start of every request (`App\Http\Middleware\ApplySettings`), so `config('okaynauto.low_stock_level')`,
  `okaynauto.markup_rates`, `okaynauto.billing_due_days`, the store name and the sign-out time follow Settings.
- **Tests** run on the `okaynauto_test` PostgreSQL database with the seeded sample records; each test is signed in as
  the owner (`$this->actingAs($this->user('maricel'))` for another account, `$this->signOut()` for a guest) and its
  changes are rolled back. `actingAs()` also switches the database role, as on the website. A test that
  sets up rows directly (not through a page) wraps the writes in `$this->asFixtures(fn () => …)`, which runs them as
  `okn_test_fixtures`, a test-only role with write privileges in `okaynauto_test` only. Each wired form gets tests that it saves, refuses bad input, refuses the wrong role and
  writes its audit entry. PostgreSQL id sequences are not rolled back: find a new row by its code or SKU, not a fixed id.
- **Services read many times per page** (`ProductService`, `SupplierService`, `PurchaseRecords`, `SaleRecords`, Billing's
  `Ledger`, `SettingService`, `RoleService`) are `scoped` in `AppServiceProvider` and keep a memo of their rows; a save clears it (`refresh()`).
  Import the class in the provider: a scoped binding to a name that is not imported silently binds nothing.
- **Dates:** every screen counts from the real `today()`: this month's report period, days to a due date, late
  orders, "Receipts today" and aging. New records (sign-ins, audit entries, saves) use the real time, and their date
  fields default to and are checked against `today()` (delivery and payment dates). The tests pin `today()` to
  Dec 7, 2026 (`Tests\TestCase::TODAY`); the database's `now()` cannot be pinned, so tests that write dates use
  `databaseNow()`.
  The PostgreSQL session runs in the app's time zone (`config/database.php`, `timezone`), so the database's own `now()`
  agrees with the app's.
