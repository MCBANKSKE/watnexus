@php
    // All absolute URLs come from APP_URL so links shared on WhatsApp, Facebook,
    // LinkedIn and X always point at the real domain (never localhost or /public).
    $base = rtrim((string) config('app.url'), '/');
    $path = trim(request()->path(), '/');
    $canonical = $base.($path === '' ? '/' : '/'.$path);

    $siteName = config('seo.site_name', 'WatNexus');
    // Inline @section values arrive HTML-escaped; decode so they are escaped exactly once below.
    $section = fn (string $name, string $default) => trim(html_entity_decode($__env->yieldContent($name, $default), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    $title = $section('title', config('seo.default_title'));
    $description = $section('description', config('seo.default_description'));
    $robots = $section('robots', 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1');
    $indexable = ! str_contains($robots, 'noindex');
    $ogType = $section('og_type', 'website');
    $image = $section('og_image', $base.'/assets/images/social/og-image.jpg');
    $imageAlt = $siteName.' — WhatsApp Business API for bulk messaging, OTP and team inbox';
    $fbAppId = config('services.whatsapp.app_id');
    $locale = config('seo.locale', 'en_KE');

    // Page keywords first, then the site-wide ones; no duplicates.
    $keywords = collect(preg_split('/\s*,\s*/', $section('keywords', '')))
        ->merge(config('seo.keywords', []))
        ->map(fn ($k) => trim((string) $k))->filter()
        ->unique(fn ($k) => mb_strtolower($k))
        ->take(25)->implode(', ');

    $organization = array_filter([
        '@type' => 'Organization',
        '@id' => $base.'/#organization',
        'name' => $siteName,
        'url' => $base.'/',
        'logo' => ['@type' => 'ImageObject', 'url' => $base.'/android-chrome-512x512.png', 'width' => 512, 'height' => 512],
        'description' => config('seo.default_description'),
        'email' => config('app.support_email') ?: null,
        'areaServed' => collect(config('seo.area_served', []))->map(fn ($c) => ['@type' => 'Country', 'name' => $c])->all() ?: null,
        'sameAs' => config('seo.same_as') ?: null,
        'contactPoint' => config('app.support_email') ? [
            '@type' => 'ContactPoint',
            'contactType' => 'customer support',
            'email' => config('app.support_email'),
            'availableLanguage' => ['English'],
        ] : null,
    ]);

    $graph = [
        $organization,
        [
            '@type' => 'WebSite',
            '@id' => $base.'/#website',
            'name' => $siteName,
            'url' => $base.'/',
            'inLanguage' => config('seo.language', 'en'),
            'publisher' => ['@id' => $base.'/#organization'],
        ],
        [
            '@type' => 'WebPage',
            '@id' => $canonical.'#webpage',
            'url' => $canonical,
            'name' => $title,
            'description' => $description,
            'inLanguage' => config('seo.language', 'en'),
            'isPartOf' => ['@id' => $base.'/#website'],
            'primaryImageOfPage' => ['@type' => 'ImageObject', 'url' => $image],
        ],
    ];

    // Pages add their own nodes (FAQPage, Product offers, BreadcrumbList, ...)
    // with @push('schema') — each push is one JSON-encoded node.
    foreach (array_filter(array_map('trim', explode("\n", $__env->yieldPushContent('schema')))) as $node) {
        $decoded = json_decode(html_entity_decode($node, ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);
        if (is_array($decoded)) {
            $graph[] = $decoded;
        }
    }

    $jsonLd = ['@context' => 'https://schema.org', '@graph' => $graph];
@endphp
    <title>{{ $title }}</title>
    <meta name="description" content="{{ $description }}">
    @if ($keywords !== '')
    <meta name="keywords" content="{{ $keywords }}">
    @endif
    <meta name="robots" content="{{ $robots }}">
    <meta name="author" content="{{ $siteName }}">
    <meta name="format-detection" content="telephone=no">
    @if ($indexable)
    <link rel="canonical" href="{{ $canonical }}">
    <link rel="alternate" hreflang="{{ config('seo.language', 'en') }}" href="{{ $canonical }}">
    <link rel="alternate" hreflang="x-default" href="{{ $canonical }}">
    @endif

    {{-- Open Graph: WhatsApp, Facebook, LinkedIn, Telegram, Slack --}}
    <meta property="og:type" content="{{ $ogType }}">
    <meta property="og:site_name" content="{{ $siteName }}">
    <meta property="og:locale" content="{{ $locale }}">
    <meta property="og:url" content="{{ $canonical }}">
    <meta property="og:title" content="{{ $title }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:image" content="{{ $image }}">
    <meta property="og:image:secure_url" content="{{ $image }}">
    <meta property="og:image:type" content="image/jpeg">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="{{ $imageAlt }}">
    @if ($fbAppId)
    <meta property="fb:app_id" content="{{ $fbAppId }}">
    @endif

    {{-- X / Twitter --}}
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $title }}">
    <meta name="twitter:description" content="{{ $description }}">
    <meta name="twitter:image" content="{{ $image }}">
    <meta name="twitter:image:alt" content="{{ $imageAlt }}">

    {{-- Icons & app --}}
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="48x48">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="manifest" href="{{ asset('site.webmanifest') }}">
    <meta name="application-name" content="{{ $siteName }}">
    <meta name="apple-mobile-web-app-title" content="{{ $siteName }}">
    <meta name="theme-color" content="#25d366">

    <script type="application/ld+json">{!! json_encode($jsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
