# OkayNAuto: coding conventions

These rules keep the eight modules consistent while several people build screens in parallel.
When in doubt, copy the pattern of the Dashboard module (route → controller → service → view), which is the reference.

## 0. Module status and ownership

| Module | Status |
|---|---|
| Dashboard | Built: owns no data; every card reads the owning module's service (Sales, Billing, Suppliers, Purchasing, Inventory) |
| Login | Built (stub: any username/password signs in) |
| Reusable components, layouts, sidebar | Built |
| Inventory | Built (sample data): Products (list, details, add, edit; unit conversions such as 1 box = 12 bottles; price = cost + markup from `okaynauto.markup_rates`, rounded to the nearest ₱5), Categories (the 22 categories are in `CategoryService::NAMES`), Stock Movements (read from Sales and Purchasing; section 15), Physical Counts. Forms validate (unique category and SKU, pack units other than the product's unit, no stock below zero, a finished count needs every product), then answer with `pending()` |
| Customers & Billing | Built (sample data): Customers, Statements of Account, Customer Payments. Records in `Services/Billing/Ledger` (customers, payments; receipts are the credit sales in `Services/Sales/SaleRecords`); rules in section 12. Forms validate (unique customer name, owner approval, check or transfer number), then answer with `pending()` |
| Suppliers | Built (sample data): Supplier List, Price Comparison, Accounts Payable. Records in `Services/Suppliers/SupplierService` (profiles, payables) and `SupplierCostService` (what each supplier sells, at what cost); products are Inventory's and costs come from Purchasing deliveries and quotes (section 15); forms validate, then answer with `pending()` |
| Administration | Built (sample data): Users, Roles & Permissions, Audit Trail, Backup & Restore, Settings. Records in `Services/Admin/*Service`; forms validate, then answer with `pending()`. Shared: `js/pages/admin.js`; restores and deletes use the shared confirmation dialog with a reason and a typed word. Rules: users are never deleted; you cannot change your own role or deactivate yourself; the last active owner keeps the Owner role; the Owner role is not editable and owner-only permissions stay owner-only; audit entries have no edit or delete routes; a restore needs the word RESTORE and a reason; the newest good backup cannot be deleted |
| Sales | Built (sample data): New Sale (POS), Sales History, Receipt (printable, release pending items, cancellation request and owner approval), Returns & Exchanges (list, new return from a receipt, printable return slip). Records in `Services/Sales/SaleService` and `ReturnService`; forms validate, then answer with `pending()`; rules in section 13 |
| Purchasing | Built (sample data): Purchase Orders (list with status and supplier filters, new order with line items, details with ordered/received/rejected/outstanding, cancel), Receive Delivery (partial, rejected with reason, cost changes, invoice difference with reason; printable receiving report), Supplier Returns (list, new return from a delivery, replacement received). Records in `Services/Purchasing/PurchaseService` and `SupplierReturnService`; forms validate, then answer with `pending()`; rules in section 14 |
| Reports | **Placeholder**: each sidebar link opens a "not built yet" page |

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
  Enums/                    Role, PaymentType, BalanceStatus, StockStatus, MovementType, CountStatus, PaymentMethod, PaymentTerm, SupplierStatus, UserStatus, SignInResult, PermissionLevel, AuditEvent, BackupStatus, BackupType, SaleStatus, ItemCondition, ReturnResolution, PurchaseOrderStatus, RejectReason, SupplierReturnStatus (add your module's statuses here)
  Http/Controllers/         DashboardController, Auth/LoginController; add <Module>/ folders (Inventory, Purchasing, …)
  Http/Middleware/          PlainQueryValues (URL filters are plain text; registered in bootstrap/app.php)
  Services/<Module>/        business logic + data access (module services hold sample data for now; DashboardService only reads other modules' services)
  Support/                  Navigation (sidebar menu), Format (money/date), Pages (lists in pages), DocumentNumber
                            (SR-0154, PO-0062…), Period (date ranges), Csv (Excel downloads), SampleData (phase 1 only)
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
  A paged list that can be printed prints every row (section 8).
- **Document numbers** (SR-0154, RT-0012, PO-0062, DR-0031, SRN-0004, ADJ-0009, SOA-004-…) are built with
  `App\Support\DocumentNumber::make('DR', 31)` and read back with `DocumentNumber::id('DR-0031')`; never pad numbers
  by hand (`ComponentRenderTest` checks).
- **Periods.** A screen with figures for a date range puts `<x-period-picker :period="$period" />` in its page
  header, with `$period = App\Support\Period::fromRequest($request)` in the controller (`?period=today|week|month`,
  or `custom` with `from` and `to`). "This week" starts on Monday; "this week" and "this month" run up to today.
  Bad or missing dates fall back to the default period, dates in the wrong order are swapped, and a custom range is
  at most 366 days. The picker is hidden on paper, so write `$period->name()` and `$period->dates()`
  ("Dec 1 – Dec 7, 2026") on the page. The dashboard is the example; Reports will use the same picker.
- **CSV downloads** (for Excel) go through `App\Support\Csv::download('audit-trail', $headings, $rows)`: UTF-8 with a
  BOM so ₱ shows, quotes and line breaks handled, the file named `<name>-<date>.csv`, and a cell starting with
  `= + - @` saved as text, never as a formula. Give amounts as plain numbers (1234.5) and dates as `Y-m-d H:i`. The
  export link keeps the list's filters and exports every row, not just the page. Audit Trail is the example.
- **PDF** is the browser's own "Save as PDF" in the print dialog; there is no PDF package. Label a paged list's
  print link "Print / PDF" (section 8 explains printing every row).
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
- Cost and profit columns are owner-only. Leave a `{{-- owner only --}}` comment so they are easy to gate in phase 2.

## 7. Sidebar and roles

The menu is defined once in `App\Support\Navigation`. To add a screen: add the route, then add a child entry with
`label`, `route` and `active` pattern. Each module lists the `Role` cases that can see it.
Roles are **not enforced** yet. Until auth exists, the placeholder user comes from `config('okaynauto.demo_user')`.

## 8. Styling

- Bootstrap 5.3 utilities first. Add custom SCSS only when utilities aren't enough.
- Brand colours live in `resources/scss/abstracts/_variables.scss` (also exposed as `--ona-*` CSS variables).
- Print styles (receipts, SOA, reports) are in `resources/scss/_print.scss`. Use `d-print-none` to hide extras.
  Paper never shows buttons or page links (both are hidden in print). A paged list's Print button is a link to
  `App\Support\Pages::printUrl()`: the same filters with `?print=1`, which puts every row on one page, and
  `js/components/print-on-load.js` then opens the print dialog (and drops `print=1` from the address).
- **Readable colours (WCAG AA, 4.5:1).** Cards, tables, pop-ups and inputs are white (`$body-bg: #fff`); the page
  behind them is `$ona-slate-50`. Grey text is `text-secondary` (#5c636a), links #0a58ca, red `$danger` #c82333,
  all 4.5:1 or better on both. Green, yellow and cyan are for fills (badges, icons, solid buttons): as text,
  `.text-success/-warning/-info` and outlined buttons use the darker `--bs-*-text-emphasis` shade
  (`base/_base.scss`). Never set a light colour as text. `AccessibilityAndInputTest` works the ratios out from
  `_variables.scss`; pick colours that keep it passing.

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
- Sample data is written around `SampleData::TODAY` (Dec 7, 2026) so due dates and aging don't drift; real data uses today(). It is the only "today": due dates, payment-date limits and the dashboard date all read it.

## 13. Sales, pending items and returns

- **Cash or credit.** A cash sale needs the amount received (at least the total) and shows the change. A credit sale
  needs a trusted customer, is refused for a customer on credit hold (until the owner allows an exception) and
  cannot go over their available credit. Walk-in customers pay cash.
- **Every credit sale is a Billing receipt.** The stored sales are in `SaleRecords`; `SaleService` and Billing's `Ledger`
  (`SaleRecords::creditSales()`) both read them, so a receipt always has the sale's number, customer, date, total and
  products, and goes on that month's SOA. Never type receipts in Billing. A sale whose cancellation was approved is
  not a receipt. `SaleRecords` depends only on Inventory, because Sales reads Billing for credit limits and holds.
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
  `CustomerService`; supplier payments due read `SupplierService`; recent deliveries read `PurchaseService`; low stock reads
  `ProductService`. A new dashboard card must read the owning module's service, never its own list (`DashboardRulesTest`).
- **The audit trail matches the modules.** Billing payment entries (OR-) match Ledger payments (date, amount, who recorded
  them), statement entries name real SOA numbers, and Inventory adjustment and count entries (ADJ-, PC-) match Inventory's
  records. Everyone named in Inventory has a user account (`AuditTrailRulesTest`).

## 14. Purchasing, deliveries and supplier returns

- **Numbers:** purchase orders `PO-0000`, deliveries `DR-0000`, supplier returns `SRN-0000`. The next numbers come from
  `PurchaseService::nextOrderNumber()`/`nextDeliveryNumber()` and `SupplierReturnService::nextNumber()`.
- **The owner creates and cancels purchase orders.** An order is for one active supplier; each product appears once, with
  a quantity and the supplier's unit cost (starting at the product's current cost). The dashboard's low-stock card opens
  a new order with those products (`?product[]=`); a supplier page opens one for that supplier (`?supplier=`).
- **Outstanding = ordered − accepted − rejected.** Rejected items count as delivered on the order: they are not stocked
  and not billed; if still needed, they go on a new order. Cancelling an order with no deliveries makes it "Cancelled";
  cancelling the rest of a part-delivered order makes it "Closed short".
- **Receiving a delivery** is against one open order. For each line enter accepted and rejected (with a reason: damaged,
  wrong item, expired), never more than is outstanding. Only accepted items go into stock (Inventory "Delivery"
  movement, same date and quantity).
- **Every delivery is one supplier invoice in Accounts Payable.** The stored orders and deliveries are in
  `PurchaseRecords` (no dependencies); Accounts Payable builds each invoice from `PurchaseRecords::invoices()` (invoice
  number, PO, delivery, date, amount) and works out the due date from the supplier's payment term. `SupplierService`
  keeps only the payments on each invoice; never type an invoice there. The invoice total may differ from the accepted goods (delivery charge, rounding,
  discount) only with a reason in `adjustment_note`. An invoice number already in Accounts Payable is refused.
- **A changed unit cost on delivery** updates the product's cost (and price, by its markup) from that delivery on.
  DR-0031 (Dec 6, 11:30) brought Bayview's new price list; earlier deliveries are at the old costs.
- **Supplier returns** start from a delivery: only accepted items not yet returned and still in stock can go back
  (Inventory "Supplier return" movement). The supplier either **replaces** them ("Awaiting replacement" until marked
  "Replacement received") or **credits** them against the invoice.
- Suppliers' purchase history and invoice pages, and the dashboard's recent deliveries, read `PurchaseService`.
  `PurchasingRulesTest` checks that deliveries match payables, stock movements and costs; `AuditTrailRulesTest` checks
  the PO-, DR- and SRN- audit entries.

## 15. One product list, stock that adds up

- **Inventory owns the products.** Every module uses `ProductService` ids, names and SKUs; no module keeps its own
  product list. Suppliers' products and Price Comparison show, per supplier, the unit cost on its **latest delivery**
  (Purchasing) with that date as "Last purchased", or its latest **quote** (`SupplierCostService::quoteRows()`) when that is
  newer or nothing was delivered yet. A new purchase order starts each line at the chosen supplier's cost
  (`SupplierCostService::costsBySupplier()`).
- **Stock movements are read, not typed.** `StockMovementService` builds the history since `StockMovementService::FROM`
  (Dec 1) from the modules that own each event: released sale items, and their return when a cancellation is approved
  (Sales); sellable customer returns and exchanges (Sales); accepted delivery items and supplier returns (Purchasing);
  completed count variances (Physical Counts). It owns only stock adjustments (ADJ-): the Stock Movements form records
  an adjustment only (a non-zero change with a reason, never below zero); other movements are recorded in their module.
- **The numbers add up.** A product's stock now = its quantity on Dec 1 + every movement since, never below zero on the
  way. A count sheet's "recorded" quantity is the stock when the count started (in progress) or was completed. An item
  is left pending only when everything on hand was released. When you change sample sales, deliveries or returns,
  update `ProductService` stock and the count sheets to match; `StockRulesTest` names what is off.
- **Services depend one way:** `ProductService` → `SupplierService` → `PurchaseService` → `SupplierCostService`.
  `SupplierService` never calls `PurchaseService`; where a Suppliers page needs purchases (supplier history, the
  invoice's order and delivery), its controller adds them from `PurchaseService` (`PurchasingRulesTest` checks this).
  Stored records that two modules share live in a class with no dependencies that both read: `SaleRecords` (Sales
  and Billing receipts) and `PurchaseRecords` (Purchasing and Accounts Payable).
- **One setting, one place.** The low-stock level is `config('okaynauto.low_stock_level')`, read only through
  `StockStatus::isLow()` (dashboard, product badges, the purchase order's low-stock shortcut, Settings' default). The
  return period is `config('okaynauto.return_days')` (return rules, receipts, Settings' receipt message).
  Starting values for new records are `config('okaynauto.default_credit_limit')` (the new-customer form) and
  `config('okaynauto.default_markup')` (the Add product form); Settings shows the same values.
