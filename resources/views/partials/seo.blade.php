@php
    // All absolute URLs come from APP_URL so links shared on WhatsApp, Facebook,
    // LinkedIn and X always point at the real domain (never localhost or /public).
    $base = rtrim((string) config('app.url'), '/');
    $path = trim(request()->path(), '/');
    $canonical = $base.($path === '' ? '/' : '/'.$path);

    $siteName = 'WatNexus';
    // Inline @section values arrive HTML-escaped; decode so they are escaped exactly once below.
    $section = fn (string $name, string $default) => trim(html_entity_decode($__env->yieldContent($name, $default), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    $title = $section('title', $siteName.' — WhatsApp Business messaging, OTP & bulk campaigns');
    $description = $section('description', 'Connect your WhatsApp Business number in minutes, send personalised bulk campaigns and deliver OTP codes and notifications from your own systems with one API.');
    $robots = $section('robots', 'index, follow, max-image-preview:large');
    $ogType = $section('og_type', 'website');
    $image = $section('og_image', $base.'/assets/images/social/og-image.jpg');
    $imageAlt = $siteName.' — WhatsApp Business messaging, OTP API and bulk campaigns';
    $fbAppId = config('services.whatsapp.app_id');

    $jsonLd = [
        '@context' => 'https://schema.org',
        '@graph' => array_values(array_filter([
            [
                '@type' => 'Organization',
                '@id' => $base.'/#organization',
                'name' => $siteName,
                'url' => $base.'/',
                'logo' => $base.'/android-chrome-512x512.png',
                'email' => config('app.support_email') ?: null,
            ],
            [
                '@type' => 'WebSite',
                '@id' => $base.'/#website',
                'name' => $siteName,
                'url' => $base.'/',
                'publisher' => ['@id' => $base.'/#organization'],
            ],
            $path === '' ? [
                '@type' => 'SoftwareApplication',
                'name' => $siteName,
                'url' => $base.'/',
                'applicationCategory' => 'BusinessApplication',
                'operatingSystem' => 'Web',
                'description' => $description,
                'image' => $image,
                'publisher' => ['@id' => $base.'/#organization'],
            ] : null,
        ])),
    ];
@endphp
    <title>{{ $title }}</title>
    <meta name="description" content="{{ $description }}">
    <meta name="robots" content="{{ $robots }}">
    <link rel="canonical" href="{{ $canonical }}">

    {{-- Open Graph: WhatsApp, Facebook, LinkedIn, Telegram, Slack --}}
    <meta property="og:type" content="{{ $ogType }}">
    <meta property="og:site_name" content="{{ $siteName }}">
    <meta property="og:locale" content="en_US">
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
