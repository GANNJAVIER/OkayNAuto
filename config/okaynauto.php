<?php

/*
|--------------------------------------------------------------------------
| OkayNAuto store settings
|--------------------------------------------------------------------------
| Business information printed on receipts and Statements of Account,
| plus billing rules from the client interview. These will move to the
| System Administration > Settings screen once the database is in place.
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

    'billing' => [
        // Monthly cutoff is the last day of each month.
        'cutoff' => 'end_of_month',
        // Payment is generally due 7–15 days after cutoff.
        'due_days_after_cutoff' => 15,
    ],

    // Placeholder signed-in user for frontend-first development (no auth yet).
    'demo_user' => [
        'name' => 'Store Owner',
        'role' => 'owner',
    ],

];
