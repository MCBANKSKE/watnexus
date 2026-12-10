@extends('layouts.site')

@section('title', 'Contact — WatNexus')
@section('description', 'Get help with WatNexus, the WhatsApp Business API platform for Kenya and Africa: contact support, read the documentation and troubleshooting guides.')
@section('keywords', 'WatNexus support, WhatsApp Business API support Kenya, contact WatNexus')

@section('content')
    <section class="page-hero">
        <div class="wrap">
            <span class="kicker">Contact</span>
            <h1>How can we help?</h1>
            <p>Most answers are in the documentation. If you're stuck, our team is happy to help you get your WhatsApp messaging running.</p>
        </div>
    </section>

    <div class="wrap page-body">
        <div class="contact-grid">
            <article class="card">
                <div class="card__icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20V3H6.5A2.5 2.5 0 0 0 4 5.5z"/><path d="M4 19.5A2.5 2.5 0 0 0 6.5 22H20v-5"/></svg></div>
                <h3>Guides</h3>
                <p>Step-by-step help for connecting WhatsApp, templates, contacts and campaigns.</p>
                <a class="text-link" href="{{ route('docs.index') }}">Open the docs →</a>
            </article>
            <article class="card">
                <div class="card__icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="10"/><path d="M9.1 9a3 3 0 0 1 5.8 1c0 2-3 3-3 3M12 17h.01"/></svg></div>
                <h3>Troubleshooting</h3>
                <p>Fixes for common connection problems, delivery errors and API responses.</p>
                <a class="text-link" href="{{ route('docs.show', 'troubleshooting') }}">Troubleshooting & FAQ →</a>
            </article>
            <article class="card">
                <div class="card__icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg></div>
                @if ($email = config('app.support_email'))
                    <h3>Email support</h3>
                    <p>Send us your company name and what you were trying to do — we usually reply within one business day.</p>
                    <a class="text-link" href="mailto:{{ $email }}">{{ $email }}</a>
                @else
                    <h3>Developers</h3>
                    <p>Every endpoint, field, error code and webhook event, with examples.</p>
                    <a class="text-link" href="{{ route('docs.show', 'api-reference') }}">API reference →</a>
                @endif
            </article>
        </div>
    </div>
@endsection
