<?php

/*
|--------------------------------------------------------------------------
| WhatsApp (Meta) message pricing
|--------------------------------------------------------------------------
| Used for the public pricing page, the campaign cost estimate and the
| calculator. Meta bills the business directly (WatNexus is a Tech Provider
| and never pays or marks up these fees). Meta updates rates every quarter:
| check https://developers.facebook.com/docs/whatsapp/pricing and update
| the numbers and "updated" date below.
|
| Rates are USD per delivered template message, by the RECIPIENT's country.
*/

return [

    'updated' => '2026-10-01',

    'source_url' => 'https://developers.facebook.com/docs/whatsapp/pricing',

    'billing_url' => 'https://business.facebook.com/billing_hub/accounts',

    'currency' => 'USD',

    // Approximate conversions shown next to USD figures (Meta bills in your account currency).
    'display_rates' => [
        'KES' => (float) env('WHATSAPP_PRICING_KES_PER_USD', 129),
    ],

    'categories' => [
        'marketing' => ['label' => 'Marketing', 'example' => 'Offers, announcements, newsletters, abandoned carts'],
        'utility' => ['label' => 'Utility', 'example' => 'Order confirmations, delivery updates, reminders, receipts'],
        'authentication' => ['label' => 'Authentication', 'example' => 'One-time passcodes (OTP) for login and verification'],
    ],

    'markets' => [
        'rest_of_africa' => [
            'label' => 'Kenya & rest of Africa',
            'note' => 'All African countries except Egypt, Nigeria and South Africa, which have their own rates.',
            'rates' => ['marketing' => 0.0225, 'utility' => 0.004, 'authentication' => 0.004],
            'countries' => [
                'DZ', 'AO', 'BJ', 'BW', 'BF', 'BI', 'CV', 'CM', 'CF', 'TD', 'KM', 'CG', 'CD', 'CI', 'DJ', 'GQ', 'ER', 'SZ',
                'ET', 'GA', 'GM', 'GH', 'GN', 'GW', 'KE', 'LS', 'LR', 'LY', 'MG', 'MW', 'ML', 'MR', 'MU', 'MA', 'MZ', 'NA',
                'NE', 'RW', 'ST', 'SN', 'SC', 'SL', 'SO', 'SS', 'SD', 'TZ', 'TG', 'TN', 'UG', 'ZM', 'ZW',
            ],
        ],
    ],

];
