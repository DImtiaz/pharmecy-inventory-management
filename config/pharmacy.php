<?php

return [
    // Shows demo credentials on the login page and enables `demo:reset` scheduling.
    'demo_mode' => (bool) env('DEMO_MODE', false),

    'currency_symbol' => '৳',

    'invoice_prefix' => 'INV',

    // Defaults for shop settings (overridable in Settings screen).
    'defaults' => [
        'max_discount_percent' => 10,
        'near_expiry_days' => [90, 60, 30],
        'purchase_expiry_warning_months' => 6,
        'price_change_warning_percent' => 15,
        'printer_width' => '80mm',
        'receipt_footer' => 'Thank you. Medicines once sold are returnable within 7 days with receipt.',
    ],
];
