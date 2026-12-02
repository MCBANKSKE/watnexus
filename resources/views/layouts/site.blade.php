<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'WatNexus — WhatsApp Business messaging, OTP & bulk campaigns')</title>
    <meta name="description" content="@yield('description', 'Connect your WhatsApp Business number in minutes, send personalised bulk campaigns and deliver OTP codes and notifications from your own systems with one API.')">
    <meta property="og:title" content="@yield('title', 'WatNexus')">
    <meta property="og:description" content="@yield('description', 'WhatsApp Business messaging, OTP and bulk campaigns for every business.')">
    <meta name="theme-color" content="#25d366">
    <link rel="icon" type="image/png" href="{{ asset('assets/images/favicon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;600&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/site.css', 'resources/js/site.js'])
    @stack('head')
</head>
<body class="@yield('body-class')">
    <a class="sr-only" href="#main">Skip to content</a>
    @if (session()->has(\App\Services\Admin\ImpersonationService::SESSION_KEY))
        @include('filament.impersonation-banner')
    @endif

    <header class="site-header">
        <div class="wrap site-header__inner">
            <a class="brand" href="{{ route('home') }}" aria-label="WatNexus home">
                <img src="{{ asset('assets/images/favicon.png') }}" alt="" width="32" height="32">
                <span>Wat<b>Nexus</b></span>
            </a>

            <nav class="site-nav" aria-label="Main">
                <a href="{{ route('home') }}#features">Features</a>
                <a href="{{ route('home') }}#how-it-works">How it works</a>
                <a href="{{ route('home') }}#developers">Developers</a>
                <a href="{{ route('docs.index') }}" @if (request()->routeIs('docs.*')) aria-current="page" @endif>Docs</a>
                <a href="{{ route('home') }}#faq">FAQ</a>
            </nav>

            <div class="site-header__actions">
                <button class="icon-button" type="button" data-theme-toggle aria-label="Toggle dark mode">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
                </button>
                @auth
                    <a class="btn btn--primary" href="{{ url('/admin') }}">Dashboard</a>
                @else
                    <a class="btn btn--ghost" href="{{ route('login') }}">Log in</a>
                    <a class="btn btn--primary" href="{{ route('register') }}">Get started</a>
                @endauth
                <button class="icon-button nav-toggle" type="button" data-nav-toggle aria-label="Open menu" aria-expanded="false">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
                </button>
            </div>
        </div>
    </header>

    <main id="main">
        @if (session('status') && ! request()->routeIs('login', 'password.*', 'verification.*'))
            <div class="wrap" style="padding-top: 20px;">
                <div class="alert alert--success" role="status">{{ session('status') }}</div>
            </div>
        @endif
        @yield('content')
    </main>

    <footer class="site-footer">
        <div class="wrap">
            <div class="site-footer__grid">
                <div>
                    <a class="brand" href="{{ route('home') }}">
                        <img src="{{ asset('assets/images/favicon.png') }}" alt="" width="32" height="32">
                        <span>Wat<b>Nexus</b></span>
                    </a>
                    <p style="max-width: 22rem;">WhatsApp Business messaging for companies of every size: connect your number, reach customers in bulk and plug OTPs and notifications into your own systems.</p>
                </div>
                <div>
                    <h4>Product</h4>
                    <ul>
                        <li><a href="{{ route('home') }}#features">Features</a></li>
                        <li><a href="{{ route('home') }}#how-it-works">How it works</a></li>
                        <li><a href="{{ route('register') }}">Create an account</a></li>
                        <li><a href="{{ route('contact') }}">Contact</a></li>
                    </ul>
                </div>
                <div>
                    <h4>Docs</h4>
                    <ul>
                        <li><a href="{{ route('docs.show', 'getting-started') }}">Getting started</a></li>
                        <li><a href="{{ route('docs.show', 'campaigns') }}">Bulk campaigns</a></li>
                        <li><a href="{{ route('docs.show', 'otp') }}">OTP verification</a></li>
                        <li><a href="{{ route('docs.show', 'api-reference') }}">API reference</a></li>
                    </ul>
                </div>
                <div>
                    <h4>Legal</h4>
                    <ul>
                        <li><a href="{{ route('privacy-policy') }}">Privacy policy</a></li>
                        <li><a href="{{ route('terms-of-service') }}">Terms of service</a></li>
                        <li><a href="{{ route('data-deletion') }}">Data deletion</a></li>
                    </ul>
                </div>
            </div>
            <div class="site-footer__bottom">
                <span>&copy; {{ date('Y') }} WatNexus. All rights reserved.</span>
                <span>WhatsApp is a trademark of Meta Platforms, Inc. WatNexus uses the official WhatsApp Business Platform.</span>
            </div>
        </div>
    </footer>

    @stack('scripts')
</body>
</html>
