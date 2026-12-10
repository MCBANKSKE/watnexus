<?php

/*
| Search engine settings for the public site. Page views override title,
| description and keywords with @section('title'|'description'|'keywords').
*/
return [
    'site_name' => 'WatNexus',

    'default_title' => 'WhatsApp Business API Kenya — Bulk Messaging & OTP | WatNexus',

    'default_description' => 'Send bulk WhatsApp messages, OTP codes and alerts on the official WhatsApp Business API. Shared team inbox, M-Pesa billing and a 7-day free trial.',

    // Added to every page's own keywords (brand and core service terms).
    'keywords' => [
        'WatNexus',
        'WhatsApp Business API',
        'WhatsApp Business API Kenya',
        'WhatsApp Cloud API',
        'bulk WhatsApp messaging',
    ],

    'locale' => 'en_KE',

    'language' => 'en-KE',

    // Where the service is sold (Organization / SoftwareApplication schema).
    'area_served' => ['Kenya', 'Uganda', 'Tanzania', 'Rwanda', 'Nigeria', 'Ghana', 'South Africa'],

    // Public profiles for the Organization schema (sameAs), e.g. LinkedIn, X, Facebook page.
    'same_as' => array_values(array_filter(explode(',', (string) env('SEO_SAME_AS', '')))),
];
