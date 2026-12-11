<?php

/*
|--------------------------------------------------------------------------
| OkayNAuto store settings
|--------------------------------------------------------------------------
| Business information shown in the app (footer, receipts, statements).
| These will move to the System Administration > Settings screen once the
| database is in place.
*/

return [

    'store' => [
        'name' => 'FJP Auto Supply & General Merchandise',
        'branch' => 'Main Branch',
        'address' => 'Store address',
        'contact' => 'Contact number',
        'tin' => null,
    ],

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

    // Markup choices (percent added to cost) for a product's selling price:
    // price = cost + cost × markup ÷ 100, rounded to the nearest ₱5
    // (see ProductService::priceFor()).
    'markup_rates' => [5, 10, 15, 20, 25, 30],

    // Placeholder signed-in user for frontend-first development (no auth yet).
    'demo_user' => [
        'name' => 'Store Owner',
        'role' => 'owner',
    ],

];
