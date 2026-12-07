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

    // Placeholder signed-in user for frontend-first development (no auth yet).
    'demo_user' => [
        'name' => 'Store Owner',
        'role' => 'owner',
    ],

];
