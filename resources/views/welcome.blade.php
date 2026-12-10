@extends('layouts.site')

@section('title', 'WatNexus — WhatsApp Business messaging, OTP & bulk campaigns')
@section('description', 'Send WhatsApp bulk campaigns, OTP codes and notifications from one platform. Connect your WhatsApp Business number in minutes on the official Cloud API.')

@php
    $check = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>';
@endphp

@section('content')
    {{-- ================= HERO ================= --}}
    <section class="hero">
        <div class="wrap hero__grid">
            <div data-reveal>
                <span class="eyebrow"><i></i> Official WhatsApp Business Platform</span>
                <h1>Every customer conversation, <em>one WhatsApp nexus.</em></h1>
                <p class="lead">Connect your WhatsApp Business number in minutes, send personalised bulk campaigns, and deliver OTP codes and notifications from your own systems — all from one platform.</p>
                <div class="hero__ctas">
                    <a class="btn btn--primary btn--lg" href="{{ route('register') }}">
                        Start for free
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                    </a>
                    <a class="btn btn--ghost btn--lg" href="{{ route('docs.index') }}">Read the docs</a>
                </div>
                <div class="hero__trust">
                    <span>{!! $check !!} Connect with Facebook or QR code</span>
                    <span>{!! $check !!} No WABA IDs or tokens to copy</span>
                    <span>{!! $check !!} Real-time delivery tracking</span>
                </div>
            </div>

            <div class="hero-3d" data-hero-3d aria-label="3D illustration of a phone receiving WhatsApp messages from connected businesses" role="img">
                <canvas></canvas>
                <div class="hero-3d__fallback">
                    <img src="{{ asset('assets/images/wanexus.png') }}" alt="" style="max-height: 360px;">
                </div>
                <div class="hero-3d__badge hero-3d__badge--a">✅ <span>Delivered <b>98.4%</b></span></div>
                <div class="hero-3d__badge hero-3d__badge--b">🔐 <span>OTP verified in <b>4s</b></span></div>
            </div>
        </div>

        <div class="wrap">
            <div class="stats" data-reveal>
                <div class="stat"><b>3 min</b><span>to connect a number</span></div>
                <div class="stat"><b>98%</b><span>typical WhatsApp open rate</span></div>
                <div class="stat"><b>1 API</b><span>for OTPs, alerts &amp; campaigns</span></div>
                <div class="stat"><b>24/7</b><span>delivery &amp; reply webhooks</span></div>
            </div>
        </div>
    </section>

    {{-- ================= FEATURES ================= --}}
    <section class="section" id="features">
        <div class="wrap">
            <div class="section-head" data-reveal>
                <span class="kicker">Everything in one place</span>
                <h2>Built for businesses that live on WhatsApp</h2>
                <p>From your first message to millions — onboarding, campaigns, inbox and developer tools work together.</p>
            </div>

            <div class="grid-3">
                <article class="card" data-tilt data-reveal>
                    <div class="card__icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/></svg></div>
                    <h3>One-click WhatsApp connection</h3>
                    <p>Meta's Embedded Signup connects your account and number securely.</p>
                    <ul>
                        <li>New number or existing Business app (QR)</li>
                        <li>Add &amp; verify more numbers anytime</li>
                        <li>Quality rating and messaging tier visible</li>
                    </ul>
                </article>
                <article class="card" data-tilt data-reveal>
                    <div class="card__icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M3 11l18-8-8 18-2-8-8-2z"/></svg></div>
                    <h3>Personalised bulk campaigns</h3>
                    <p>Reach thousands of customers with approved templates that feel one-to-one.</p>
                    <ul>
                        <li>CSV import &amp; contact lists</li>
                        <li>Variables like first name and order number</li>
                        <li>Schedule, track delivered &amp; read live</li>
                    </ul>
                </article>
                <article class="card" data-tilt data-reveal>
                    <div class="card__icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg></div>
                    <h3>OTP &amp; verification</h3>
                    <p>Send one-time passcodes with WhatsApp's authentication templates.</p>
                    <ul>
                        <li>Copy-code button for customers</li>
                        <li>Hashed codes, expiry &amp; attempt limits</li>
                        <li>Two API calls: generate and verify</li>
                    </ul>
                </article>
                <article class="card" data-tilt data-reveal>
                    <div class="card__icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg></div>
                    <h3>Shared team inbox</h3>
                    <p>Reply to customers who answer your campaigns, right from the dashboard.</p>
                    <ul>
                        <li>Conversations grouped per customer</li>
                        <li>Unread counts and open/closed status</li>
                        <li>Send templates to re-open chats</li>
                    </ul>
                </article>
                <article class="card" data-tilt data-reveal>
                    <div class="card__icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M16 18l6-6-6-6M8 6l-6 6 6 6"/></svg></div>
                    <h3>Developer API &amp; webhooks</h3>
                    <p>Send notifications from your app and get delivery receipts and replies back.</p>
                    <ul>
                        <li>Scoped API keys with IP allow-lists</li>
                        <li>Signed webhooks for every status</li>
                        <li>Clear errors and full message history</li>
                    </ul>
                </article>
                <article class="card" data-tilt data-reveal>
                    <div class="card__icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 2l8 4v6c0 5-3.5 9-8 10-4.5-1-8-5-8-10V6z"/></svg></div>
                    <h3>Secure by design</h3>
                    <p>Every company's data is isolated, and credentials are encrypted at rest.</p>
                    <ul>
                        <li>Encrypted Meta tokens and PINs</li>
                        <li>Opt-outs respected automatically</li>
                        <li>Verified Meta webhook signatures</li>
                    </ul>
                </article>
            </div>
        </div>
    </section>

    {{-- ================= HOW IT WORKS ================= --}}
    <section class="section section--soft" id="how-it-works">
        <div class="wrap">
            <div class="section-head" data-reveal>
                <span class="kicker">How it works</span>
                <h2>From sign-up to your first campaign in four steps</h2>
                <p>No technical setup — WatNexus guides you through every step on your dashboard.</p>
            </div>
            <div class="steps">
                <div class="step" data-reveal>
                    <h3>Create your company</h3>
                    <p>Register, add your business details and land on your dashboard checklist.</p>
                    <a href="{{ route('docs.show', 'getting-started') }}">Getting started →</a>
                </div>
                <div class="step" data-reveal>
                    <h3>Connect WhatsApp</h3>
                    <p>Continue with Facebook or scan a QR code from the WhatsApp Business app.</p>
                    <a href="{{ route('docs.show', 'connect-whatsapp') }}">Connect guide →</a>
                </div>
                <div class="step" data-reveal>
                    <h3>Get templates approved</h3>
                    <p>Write your message, add variables and submit it to Meta from the dashboard.</p>
                    <a href="{{ route('docs.show', 'templates') }}">Templates →</a>
                </div>
                <div class="step" data-reveal>
                    <h3>Send &amp; integrate</h3>
                    <p>Launch a campaign to your lists, or create an API key and send from your app.</p>
                    <a href="{{ route('docs.show', 'campaigns') }}">Campaigns →</a>
                </div>
            </div>
        </div>
    </section>

    {{-- ================= DEVELOPERS ================= --}}
    <section class="section" id="developers">
        <div class="wrap dev">
            <div data-reveal>
                <span class="kicker">For developers</span>
                <h2>OTPs and notifications in two API calls</h2>
                <p>Create an API key in the dashboard and send from any language. WatNexus picks your approved template, your default number, normalises phone numbers and retries temporary failures.</p>
                <ul class="checklist">
                    <li>{!! $check !!} <span><strong>OTP:</strong> generate, deliver and verify codes</span></li>
                    <li>{!! $check !!} <span><strong>Templates:</strong> order updates, reminders, alerts</span></li>
                    <li>{!! $check !!} <span><strong>Webhooks:</strong> sent, delivered, read, failed and replies</span></li>
                </ul>
                <a class="btn btn--primary" href="{{ route('docs.show', 'api-reference') }}">API reference</a>
                <a class="btn btn--ghost" href="{{ route('docs.show', 'otp') }}">OTP guide</a>
            </div>

            <div class="code-window" data-reveal data-tabs>
                <div class="code-window__bar">
                    <i></i><i></i><i></i>
                    <div class="tabs" role="tablist">
                        <button type="button" role="tab" data-tab="curl" aria-selected="true">cURL</button>
                        <button type="button" role="tab" data-tab="php" aria-selected="false">PHP</button>
                        <button type="button" role="tab" data-tab="node" aria-selected="false">Node.js</button>
                    </div>
                </div>
<pre data-panel="curl"><span class="tok-c"># Send a one-time passcode</span>
curl -X POST {{ url('/api/v1/otp/generate') }} \
  -H <span class="tok-s">"Authorization: Bearer $WATNEXUS_KEY"</span> \
  -H <span class="tok-s">"Content-Type: application/json"</span> \
  -d <span class="tok-s">'{"to": "+254712345678"}'</span>

<span class="tok-c"># → { "reference": "otp_7fk2…", "delivery_status": "sent" }</span>

curl -X POST {{ url('/api/v1/otp/verify') }} \
  -H <span class="tok-s">"Authorization: Bearer $WATNEXUS_KEY"</span> \
  -d <span class="tok-s">'{"reference": "otp_7fk2…", "code": "482913"}'</span></pre>
<pre data-panel="php" hidden><span class="tok-k">$response</span> = Http::<span class="tok-n">withToken</span>(env(<span class="tok-s">'WATNEXUS_KEY'</span>))
    -><span class="tok-n">post</span>(<span class="tok-s">'{{ url('/api/v1/messages/send-template') }}'</span>, [
        <span class="tok-s">'to'</span> => <span class="tok-s">'+254712345678'</span>,
        <span class="tok-s">'template'</span> => <span class="tok-s">'order_shipped'</span>,
        <span class="tok-s">'variables'</span> => [<span class="tok-s">'Jane'</span>, <span class="tok-s">'A-1001'</span>],
        <span class="tok-s">'reference'</span> => <span class="tok-s">'order-1001'</span>,
    ]);

<span class="tok-c">// 202 Accepted — delivery updates arrive on your webhook</span></pre>
<pre data-panel="node" hidden><span class="tok-k">const</span> res = <span class="tok-k">await</span> <span class="tok-n">fetch</span>(<span class="tok-s">'{{ url('/api/v1/otp/verify') }}'</span>, {
  method: <span class="tok-s">'POST'</span>,
  headers: {
    Authorization: <span class="tok-s">`Bearer ${process.env.WATNEXUS_KEY}`</span>,
    <span class="tok-s">'Content-Type'</span>: <span class="tok-s">'application/json'</span>,
  },
  body: JSON.<span class="tok-n">stringify</span>({ to: <span class="tok-s">'+254712345678'</span>, code }),
});

<span class="tok-k">if</span> (res.ok) <span class="tok-n">logUserIn</span>();</pre>
            </div>
        </div>
    </section>

    {{-- ================= USE CASES ================= --}}
    <section class="section section--soft">
        <div class="wrap">
            <div class="section-head" data-reveal>
                <span class="kicker">Use cases</span>
                <h2>What businesses send with WatNexus</h2>
            </div>
            <div class="usecases" data-reveal>
                <div class="usecase"><b>🛍️ Retail &amp; e-commerce</b><span>Order confirmations, shipping updates, abandoned cart offers.</span></div>
                <div class="usecase"><b>🏦 Fintech &amp; SACCOs</b><span>Login OTPs, transaction alerts, loan reminders.</span></div>
                <div class="usecase"><b>🏥 Clinics &amp; services</b><span>Appointment reminders and follow-ups customers actually read.</span></div>
                <div class="usecase"><b>🎓 Schools &amp; events</b><span>Fee reminders, announcements and ticket delivery.</span></div>
            </div>
        </div>
    </section>

    {{-- ================= FAQ ================= --}}
    <section class="section" id="faq">
        <div class="wrap">
            <div class="section-head" data-reveal>
                <span class="kicker">FAQ</span>
                <h2>Questions, answered</h2>
            </div>
            <div class="faq" data-reveal>
                <details>
                    <summary>Do I need a Meta developer account or technical skills?</summary>
                    <p>No. Click “Continue with Facebook” and follow Meta's steps to create or pick your WhatsApp Business Account and verify your number. WatNexus handles tokens, webhooks and number registration for you.</p>
                </details>
                <details>
                    <summary>Can I keep using the WhatsApp Business app on my phone?</summary>
                    <p>Yes. Choose “Existing WhatsApp Business app” and scan the QR code. Your number keeps working in the app while WatNexus sends campaigns and OTPs.</p>
                </details>
                <details>
                    <summary>Why do bulk messages need templates?</summary>
                    <p>WhatsApp only lets businesses start conversations with templates that Meta has approved. You write them in WatNexus, submit them in one click, and approval usually takes minutes.</p>
                </details>
                <details>
                    <summary>How many messages can I send?</summary>
                    <p>Meta sets a daily limit per number (starting at 250 new customers per day for new numbers) and raises it automatically as you send good-quality messages. The limit and quality rating are shown on your phone numbers page.</p>
                </details>
                <details>
                    <summary>How do customers opt out?</summary>
                    <p>Mark a contact as “Blocked” (manually, by CSV or through the API) and every future campaign skips them automatically.</p>
                </details>
            </div>
        </div>
    </section>

    {{-- ================= CTA ================= --}}
    <section class="wrap" data-reveal>
        <div class="cta">
            <h2>Start reaching customers on WhatsApp today</h2>
            <p>Create your company account, connect your number and send your first campaign in under ten minutes.</p>
            <div class="cta__ctas">
                <a class="btn btn--primary btn--lg" href="{{ route('register') }}">Create free account</a>
                <a class="btn btn--ghost btn--lg" href="{{ route('docs.show', 'getting-started') }}">See how it works</a>
            </div>
        </div>
    </section>
@endsection
