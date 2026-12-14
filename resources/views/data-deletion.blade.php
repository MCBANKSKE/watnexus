@extends('layouts.site')

@section('title', 'User Data Deletion — WatNexus')
@section('description', 'Instructions for requesting the deletion of your account and personal data from WatNexus, including data shared via Facebook Login.')

@section('content')
    <section class="page-hero">
        <div class="wrap">
            <span class="kicker">Legal</span>
            <h1>User Data Deletion</h1>
            
        </div>
    </section>

    <div class="wrap page-body">
        <article class="panel legal prose">
<h2>1. Delete Your Account in WatNexus</h2>
            <p>You can permanently delete your account and data yourself at any time:</p>
            <ol>
                <li>Log in at <a href="{{ route('login') }}">{{ route('login') }}</a>.</li>
                <li>Click your name at the bottom of the dashboard sidebar and choose <strong>Account settings</strong>.</li>
                <li>Click <strong>Delete account</strong>.</li>
                <li>Enter your password, type <strong>DELETE</strong> and confirm.</li>
            </ol>
            <p>If you are the only member of your company, this immediately and permanently deletes your account, your company and all of its data: WhatsApp connections and access tokens, phone numbers, contacts and contact lists, templates, campaigns, conversations and messages, API keys, webhook settings, delivery records and logs. We also stop receiving webhooks for your WhatsApp Business Account. If colleagues still use the company, only your own login is deleted.</p>
            <p>Your WhatsApp Business Account and phone numbers themselves belong to you at Meta and are not deleted; manage them in <a href="https://business.facebook.com" target="_blank" rel="noopener">Meta Business Suite</a>.</p>

            <p><strong>Using the mobile app?</strong> Account deletion is done in the web dashboard as above, from any browser (including your phone's). Signing out of the app revokes that phone's sign-in token, and uninstalling the app removes everything it stored on the device.</p>

            <h2>2. Remove WatNexus from Facebook</h2>
            <p>WatNexus uses Facebook only to connect your WhatsApp Business Account (Meta Embedded Signup). To revoke that access:</p>
            <ol>
                <li>Open <a href="https://www.facebook.com/settings?tab=business_tools" target="_blank" rel="noopener">Facebook Settings &gt; Business Integrations</a>.</li>
                <li>Find <strong>WatNexus</strong> in the list.</li>
                <li>Click <strong>Remove</strong>.</li>
            </ol>
            <p>This stops WatNexus from accessing your WhatsApp Business Account. To also delete the data already stored in WatNexus, use section 1 or send a request as described in section 3.</p>

            <h2>3. Request Deletion by Email</h2>
            <p>If you cannot access your account, you can request deletion by contacting us directly:</p>
            <ul>
                <li>Email: <a href="mailto:mcbankske@gmail.com?subject=Data%20Deletion%20Request">mcbankske@gmail.com</a></li>
                <li>Subject line: <strong>Data Deletion Request</strong></li>
                <li>Include the email address associated with your account so we can verify your identity.</li>
            </ul>
            <p>We will process verified deletion requests within 30 days.</p>

            <h2>4. What Data Is Deleted</h2>
            <ul>
                <li>Account details (name, email, password hash, profile information)</li>
                <li>Company and business setup information</li>
                <li>Contacts, contact lists, messages, campaigns, and message templates</li>
                <li>Connected WhatsApp Business accounts, phone numbers, and encrypted access tokens</li>
                <li>API keys, webhook configurations, and API request logs</li>
            </ul>

            <h2>5. Data We May Retain</h2>
            <p>Certain records may be retained where required by law (such as usage and billing records) or for legitimate security purposes. Retained data is minimized and kept only as long as necessary, as described in our <a href="{{ route('privacy-policy') }}">Privacy Policy</a>.</p>

            <h2>6. Contact Us</h2>
            <p>Questions about data deletion? Contact us at <a href="mailto:mcbankske@gmail.com">mcbankske@gmail.com</a>.</p>
        </article>
    </div>
@endsection
