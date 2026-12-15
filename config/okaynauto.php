<?php

/*
|--------------------------------------------------------------------------
| OkayNAuto store settings
|--------------------------------------------------------------------------
| Business information shown in the app (footer, receipts, statements).
| These are the starting values: once the owner saves Settings, the saved
| values are used instead (App\Http\Middleware\ApplySettings).
*/

return [

    'store' => [
        'name' => 'FJP Auto Supply & General Merchandise',
        'branch' => 'Main Branch',
        'address' => 'Store address',
        'contact' => 'Contact number',
        'tin' => null,
    ],

    // Store hours (client): Monday to Saturday 7 AM to 3 PM, Sunday 7 AM to
    // 12 NN. Sales, returns, purchase orders, deliveries and supplier returns
    // are recorded only while the shop is open (App\Support\StoreHours).
    // STORE_HOURS_ENFORCED=false turns the check off (the tests do, since they
    // run at any hour; StoreHoursTest turns it back on).
    'store_hours' => [
        'weekdays' => ['07:00', '15:00'],
        'sunday' => ['07:00', '12:00'],
        'enforced' => (bool) env('STORE_HOURS_ENFORCED', true),
    ],

    // Who built the system, shown under the sign-in form.
    'developer' => 'Syncret',

    'currency' => [
        'code' => 'PHP',
        'symbol' => '₱',
    ],

    // Billing is monthly (client decision): every credit sale in a month goes on
    // that month's Statement of Account, which is printed and handed to the
    // customer after the month ends. Payment is due this many days after the
    // month ends (November's SOA is due Dec 7). The same for every customer.
    // A customer still owing past the due date is put on credit hold until
    // the owner allows an exception.
    'billing_due_days' => 7,

    // Days after a sale that its items can be returned or exchanged, as
    // printed on receipts ("Items may be returned within 7 days"). Later
    // returns need the owner's approval.
    'return_days' => 7,

    // A product with this many or fewer on hand is "low stock" (dashboard,
    // product list badges, the new purchase order's low-stock shortcut).
    // Placeholder until the client approves per-product minimum levels;
    // Settings > Inventory shows it as the default for new products.
    'low_stock_level' => 5,

    // Markup choices (percent added to cost) for a product's selling price:
    // price = cost + cost × markup ÷ 100, rounded to the nearest ₱5
    // (see ProductService::priceFor()).
    'markup_rates' => [5, 10, 15, 20, 25, 30],

    // Rows per page on long lists (<x-pagination>, App\Support\Pages).
    'per_page' => 15,

    // Starting values for new records (Settings shows them; the forms use them).
    // Trusted customers have no credit limit (client decision, BR-08); walk-in
    // customers pay the full amount at the counter.
    'default_markup' => 25,           // percent, for a new product

    // Folder of PostgreSQL's pg_dump and pg_restore, for Backup & Restore. Empty: the
    // newest C:\Program Files\PostgreSQL\<version>\bin, else the PATH
    // (App\Services\Admin\BackupService::tool()).
    'pg_bin' => env('PG_BIN'),

];
