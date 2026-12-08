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
