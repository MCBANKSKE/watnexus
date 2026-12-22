@extends('layouts.site')

@section('title', 'Privacy Policy — WatNexus')
@section('description', 'Learn how WatNexus collects, uses, and protects your personal and business data on our WhatsApp Business messaging platform.')

@section('content')
    <section class="page-hero">
        <div class="wrap">
            <span class="kicker">Legal</span>
            <h1>Privacy Policy</h1>
            <p class="meta">Last updated: December 16, 2026</p>
        </div>
    </section>

    <div class="wrap page-body">
        <article class="panel legal prose">
<h2>1. Introduction</h2>
            <p>WatNexus ("we", "our", "us") is a multi-tenant WhatsApp Business API platform that enables businesses to send WhatsApp messages, OTP verification codes, and marketing campaigns through a unified API. This Privacy Policy explains how we collect, use, disclose, and safeguard your information when you use our platform.</p>

            <h2>2. Information We Collect</h2>
            <ul>
                <li><strong>Account information</strong> — name, email address, and password when you register.</li>
                <li><strong>Company information</strong> — company name and business details provided during setup.</li>
                <li><strong>WhatsApp Business data</strong> — WhatsApp Business account IDs, phone numbers, and access tokens (encrypted at rest).</li>
                <li><strong>Messaging data</strong> — contacts, contact lists, message content, templates, campaigns, and delivery status records you create within the platform.</li>
                <li><strong>API usage data</strong> — API request logs, IP addresses, and device/browser information for security and auditing.</li>
            </ul>

            <h2>3. How We Use Your Information</h2>
            <ul>
                <li>To provide, operate, and maintain the WatNexus platform.</li>
                <li>To send messages, OTP codes, and campaigns on your behalf through the WhatsApp Business API.</li>
                <li>To track message delivery status and provide usage analytics.</li>
                <li>To authenticate API keys and enforce permissions and rate limits.</li>
                <li>To process Meta webhooks for status updates and inbound messages.</li>
                <li>To communicate with you about your account and service updates.</li>
                <li>To comply with legal and regulatory obligations.</li>
            </ul>

            <h2>4. The WatNexus Mobile App</h2>
            <p>The WatNexus app for Android and iOS is a companion to the web dashboard for people who already have a WatNexus account. It connects only to wat-nexus.com, over an encrypted (HTTPS) connection.</p>
            <ul>
                <li><strong>Signing in</strong> — your email and password are sent to WatNexus to sign you in and are not stored on the phone. The app stores a sign-in token for that device and your selected company; signing out deletes the token from the phone and revokes it on our servers. We record the device model name with the token so you can recognise the session.</li>
                <li><strong>Business data</strong> — chats, messages, contacts and campaigns are loaded from your company's WatNexus account and shown in the app. They are the same data described in section 2 and are not kept on the phone beyond a temporary in-memory cache while the app is open.</li>
                <li><strong>Photos, videos, files and camera</strong> — the app reads a photo, video or document only when you choose one to send, and uses the camera only when you take a photo to send. The file is uploaded to WatNexus and delivered to the customer through the WhatsApp Business API. The app does not scan or upload anything else from your device.</li>
                <li><strong>Contacts on your phone</strong> — only if you tap "Add contacts from this phone" and allow Contacts access, the Android app reads the names and phone numbers in your phone's address book and shows them to you. Only the contacts you select are sent to your company's WatNexus account, at that moment; nothing else from your address book is uploaded and there is no background syncing. You can turn Contacts access off at any time in your phone's settings.</li>
                <li><strong>What the app does not do</strong> — no advertising, no analytics or tracking SDKs, no location, no access to SMS or call log, and no data is sold or shared for advertising.</li>
                <li><strong>Backups</strong> — the sign-in token is excluded from Android cloud backups and device transfers, so you sign in again on a new phone.</li>
                <li><strong>Deleting data</strong> — uninstalling the app removes everything it stored on the phone. To delete your account and its data, follow our <a href="{{ route('data-deletion') }}">data deletion instructions</a>.</li>
            </ul>

            <h2>5. Third-Party Services</h2>
            <p>Our platform integrates with <strong>Meta's WhatsApp Business API</strong>. Message content, recipient phone numbers, and related data are processed by Meta in accordance with Meta's own policies. We also use Google for sign-in (Socialite) where applicable.</p>

            <h2>6. Data Security</h2>
            <p>We apply industry-standard security measures, including encrypted WhatsApp credentials at rest, HMAC-verified webhooks, API key authentication with optional IP whitelisting, and complete company-level data isolation between tenants. However, no method of transmission over the internet is 100% secure.</p>

            <h2>7. Data Sharing</h2>
            <p>We do not sell your personal information. We share data only with Meta (as required to deliver WhatsApp messages), with service providers that help us operate the platform, or when required by law.</p>

            <h2>8. Data Retention</h2>
            <p>We retain your information for as long as your account is active or as needed to provide services, comply with legal obligations, resolve disputes, and enforce our agreements.</p>

            <h2>9. Your Rights</h2>
            <p>Depending on your jurisdiction, you may have the right to access, correct, export, or delete your personal data. See our <a href="{{ route('data-deletion') }}">Data Deletion instructions</a> or contact us at the address below to exercise these rights.</p>

            <h2>10. Cookies</h2>
            <p>We use cookies and similar technologies to keep you signed in, remember your preferences (such as theme), and understand how the platform is used.</p>

            <h2>11. Changes to This Policy</h2>
            <p>We may update this Privacy Policy from time to time. We will notify you of significant changes by email or through the platform.</p>

            <h2>12. Contact Us</h2>
            <p>If you have questions about this Privacy Policy, please contact us at <a href="mailto:mcbankske@gmail.com">mcbankske@gmail.com</a>.</p>
        </article>
    </div>
@endsection
