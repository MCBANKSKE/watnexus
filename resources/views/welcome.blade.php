@extends('layouts.site')

@section('title', 'WhatsApp Business API Kenya — Bulk Messaging & OTP | WatNexus')
@section('description', 'Send bulk WhatsApp messages, OTP codes and alerts on the official WhatsApp Business API. Shared team inbox, M-Pesa billing and a 7-day free trial.')
@section('keywords', 'WhatsApp Business API Kenya, bulk WhatsApp messaging Kenya, bulk WhatsApp sender, WhatsApp marketing Kenya, WhatsApp OTP API, WhatsApp verification code API, WhatsApp API provider Africa, WhatsApp team inbox, shared WhatsApp inbox, WhatsApp CRM Kenya, WhatsApp broadcast messages, WhatsApp notifications API, WhatsApp Cloud API, Meta Tech Provider, WhatsApp chatbot Kenya, pay with M-Pesa, SMS alternative Kenya')

@php
    $plans = rescue(fn () => \App\Models\Plan::query()->where('is_active', true)->orderBy('sort_order')->orderBy('price')->get(), collect(), false);
    $limit = fn ($value, string $unit, string $suffix = '') => ($value === null ? 'Unlimited '.\Illuminate\Support\Str::plural($unit) : number_format($value).' '.\Illuminate\Support\Str::plural($unit, $value)).$suffix;
    $check = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>';
@endphp

@php
    $faqs = [
        ['q' => 'Do I need a Meta developer account or technical skills?', 'a' => 'No. Click “Continue with Facebook” and follow Meta\'s steps to create or pick your WhatsApp Business Account and verify your number. WatNexus handles tokens, webhooks and number registration for you.'],
        ['q' => 'Can I keep using the WhatsApp Business app on my phone?', 'a' => 'Yes. Choose “Existing WhatsApp Business app” and scan the QR code. Your number keeps working in the app while WatNexus sends campaigns and OTPs.'],
        ['q' => 'Why do bulk messages need templates?', 'a' => 'WhatsApp only lets businesses start conversations with templates that Meta has approved. You write them in WatNexus, submit them in one click, and approval usually takes minutes.'],
        ['q' => 'How many messages can I send?', 'a' => 'Meta sets a daily limit per number (starting at 250 new customers per day for new numbers) and raises it automatically as you send good-quality messages. The limit and quality rating are shown on your phone numbers page.'],
        ['q' => 'What does it cost to send a message?', 'a' => 'Replies within 24 hours of a customer\'s message are free. Messages you start (campaigns, OTPs, alerts) use templates that Meta charges per message, depending on the category and the customer\'s country. Meta bills your own WhatsApp Business account, so you only pay Meta\'s price.'],
        ['q' => 'How do customers opt out?', 'a' => 'Mark a contact as “Blocked” (manually, by CSV or through the API) and every future campaign skips them automatically.'],
        ['q' => 'Is WatNexus an official WhatsApp Business API provider in Kenya?', 'a' => 'Yes. WatNexus is a Meta Tech Provider built on the official WhatsApp Business Platform (Cloud API). Businesses in Kenya and across Africa connect their own number and send through Meta directly, so there is no risk of bans from unofficial bulk senders.'],
        ['q' => 'Can I pay for WatNexus with M-Pesa?', 'a' => 'Yes. Pay for your plan with an M-Pesa prompt on your phone or through Paybill using your company\'s account number. Every plan starts with a 7-day free trial.'],
        ['q' => 'Can my whole team reply from one WhatsApp number?', 'a' => 'Yes. Invite your staff as admins or agents. Everyone works from the same shared inbox, and each reply shows who sent it.'],
    ];
@endphp

@push('schema'){!! \App\Support\Seo::json(\App\Support\Seo::faq($faqs)) !!}@endpush
@push('schema'){!! \App\Support\Seo::json(\App\Support\Seo::softwareApplication($plans, 'WhatsApp Business API platform for bulk messaging, OTP codes, notifications and a shared team inbox, with M-Pesa billing.')) !!}@endpush

@section('content')
    {{-- ================= HERO ================= --}}
    <section class="hero">
        <div class="wrap hero__grid">
            <div data-reveal>
                <span class="eyebrow"><i></i> Meta Tech Provider · Official WhatsApp Business API</span>
                <h1>Every customer conversation, <em>one WhatsApp nexus.</em></h1>
                <p class="lead">The WhatsApp Business API platform for Kenya and Africa: connect your number in minutes, send personalised bulk WhatsApp campaigns, reply as a team from one shared inbox, and deliver OTP codes and notifications from your own systems.</p>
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

    {{-- ================= PRODUCT TOUR ================= --}}
    <section class="section section--soft" id="tour">
        <div class="wrap">
            <div class="section-head" data-reveal>
                <span class="kicker">Take a look inside</span>
                <h2>One dashboard for chats, campaigns and code</h2>
                <p>Your team replies to customers, marketing sends campaigns and developers plug in the API, all on the same WhatsApp number.</p>
            </div>

            <div class="tour" data-tabs data-reveal>
                <div class="tour__tabs" role="tablist" aria-label="Product tour">
                    <button type="button" role="tab" data-tab="inbox" aria-selected="true">💬 Team inbox</button>
                    <button type="button" role="tab" data-tab="campaigns" aria-selected="false">📣 Campaigns</button>
                    <button type="button" role="tab" data-tab="api" aria-selected="false">⚡ API &amp; webhooks</button>
                </div>

                <div class="tour__frame">
                    <div class="tour__chrome"><i></i><i></i><i></i><span>wat-nexus.com/admin</span></div>

                    {{-- Inbox --}}
                    <div class="mock mock--inbox" data-panel="inbox">
                        <aside class="mock-list">
                            <div class="mock-search">Search chats…</div>
                            @foreach ([['Jane Wanjiku', 'Yes please! Deliver to Westlands 🙌', '2', '#0a8f4f'], ['Peter Otieno', '📷 Photo: My receipt', '', '#2f6bff'], ['Amina Hassan', 'Thank you, received!', '', '#c2410c'], ['Brian K.', 'Is the offer still on?', '1', '#7c3aed']] as [$n, $m, $u, $c])
                                <div class="mock-conv {{ $loop->first ? 'is-active' : '' }}">
                                    <span class="mock-av" style="background: {{ $c }}">{{ mb_substr($n, 0, 1) }}</span>
                                    <span class="mock-conv__text"><b>{{ $n }}</b><small>{{ $m }}</small></span>
                                    @if ($u)<span class="mock-badge">{{ $u }}</span>@endif
                                </div>
                            @endforeach
                        </aside>
                        <div class="mock-chat">
                            <div class="mock-chat__head"><span class="mock-av" style="background:#0a8f4f">J</span><b>Jane Wanjiku</b><span class="mock-chip">● Reply window open · 23h left</span></div>
                            <div class="mock-chat__body">
                                <div class="bubble bubble--out">🎉 Hi Jane, enjoy <b>20% off</b> fresh produce this weekend!<small>10:42 <i>✓✓</i></small></div>
                                <div class="bubble">Yes please! Can you deliver to Westlands? 🙌<small>10:45</small></div>
                                <div class="bubble bubble--out">Of course, your order is on its way 🚚<small>10:46 <i>✓✓</i></small></div>
                            </div>
                            <div class="mock-chat__input"><span>Type a reply…</span><b>Send</b></div>
                        </div>
                    </div>

                    {{-- Campaigns --}}
                    <div class="mock mock--campaign" data-panel="campaigns" hidden>
                        <div class="mock-campaign__head">
                            <div><small>Campaign</small><b>Weekend offer · 12,480 recipients</b></div>
                            <span class="mock-chip">● Sending</span>
                        </div>
                        <div class="mock-kpis">
                            @foreach ([['Sent', '12,480', 100], ['Delivered', '12,107', 97], ['Read', '10,233', 82], ['Replied', '1,874', 15]] as [$label, $value, $pct])
                                <div class="mock-kpi"><small>{{ $label }}</small><b>{{ $value }}</b><span class="bar"><i style="width: {{ $pct }}%"></i></span><em>{{ $pct }}%</em></div>
                            @endforeach
                        </div>
                        <div class="mock-template">
                            <small>Template · marketing · approved ✅</small>
                            <p>Hi <mark>@{{contact.first_name}}</mark>, enjoy <mark>20% off</mark> fresh produce this weekend!</p>
                            <span>Lists: VIP customers, Westlands · Opt-outs skipped automatically</span>
                        </div>
                    </div>

                    {{-- API --}}
                    <div class="mock mock--api" data-panel="api" hidden>
                        <table class="mock-log">
                            <thead><tr><th>Time</th><th>Request</th><th>Status</th></tr></thead>
                            <tbody>
                                <tr><td>10:41:02</td><td><code>POST /api/v1/otp/generate</code></td><td><span class="ok">201</span></td></tr>
                                <tr><td>10:41:09</td><td><code>POST /api/v1/otp/verify</code></td><td><span class="ok">200</span></td></tr>
                                <tr><td>10:42:30</td><td><code>POST /api/v1/messages/send-template</code></td><td><span class="ok">202</span></td></tr>
                                <tr><td>10:42:31</td><td><code>webhook → message.delivered</code></td><td><span class="ok">200</span></td></tr>
                            </tbody>
                        </table>
<pre class="mock-json"><span class="tok-c">// POST to your webhook URL, signed with X-WatNexus-Signature</span>
{ <span class="tok-s">"event"</span>: <span class="tok-s">"message.read"</span>,
  <span class="tok-s">"data"</span>: { <span class="tok-s">"to"</span>: <span class="tok-s">"254712345678"</span>, <span class="tok-s">"status"</span>: <span class="tok-s">"read"</span>, <span class="tok-s">"reference"</span>: <span class="tok-s">"order-1001"</span> } }</pre>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- ================= HOW IT WORKS ================= --}}
    <section class="section" id="how-it-works">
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

    {{-- ================= COMPARISON ================= --}}
    <section class="section" id="compare">
        <div class="wrap">
            <div class="section-head" data-reveal>
                <span class="kicker">Why WatNexus</span>
                <h2>Outgrown the WhatsApp Business app?</h2>
                <p>The app is great for one phone. WatNexus adds what growing teams need, on the same number.</p>
            </div>
            <div class="compare" data-reveal>
                <table>
                    <thead><tr><th scope="col"></th><th scope="col">WhatsApp Business app</th><th scope="col" class="is-us">WatNexus</th></tr></thead>
                    <tbody>
                        @foreach ([
                            ['Message thousands of customers at once', '256 per broadcast, only saved contacts', 'Unlimited lists, personalised per customer'],
                            ['Team members replying', 'A few linked devices sharing one phone', 'Whole team in one shared inbox'],
                            ['OTP codes & notifications from your system', false, 'REST API + signed webhooks'],
                            ['Delivery & read reports', 'Per message only', 'Live campaign stats and history'],
                            ['Opt-outs handled for you', false, true],
                            ['Several WhatsApp numbers', 'One per app', 'All numbers in one account'],
                        ] as [$feature, $app, $us])
                            <tr>
                                <th scope="row">{{ $feature }}</th>
                                <td data-label="WhatsApp Business app">@if ($app === false)<span class="no" aria-label="No">✕</span>@else{{ $app }}@endif</td>
                                <td class="is-us" data-label="WatNexus">@if ($us === true)<span class="yes" aria-label="Yes">✓</span>@else{{ $us }}@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    {{-- ================= PRICING ================= --}}
    <section class="section section--soft" id="pricing">
        <div class="wrap">
            <div class="section-head" data-reveal>
                <span class="kicker">Pricing</span>
                <h2>Simple, transparent pricing</h2>
                @php $trial = $plans->first(fn ($plan) => $plan->isTrial()); @endphp
                <p>{{ $plans->isNotEmpty() ? ($trial ? 'Try everything free for '.$trial->trialDays().' days, then pay WatNexus for the platform with M-Pesa.' : 'Pay WatNexus for the platform.') : 'WatNexus is free while in early access.' }} WhatsApp's own message fees are billed by Meta to your WhatsApp account at cost, with no markup.</p>
            </div>

            @if ($plans->isNotEmpty())
                <div class="plans plans--{{ min($plans->count(), 4) }}" data-reveal>
                    @foreach ($plans as $plan)
                        <article class="plan {{ $plan->is_default ? 'plan--featured' : '' }}">
                            @if ($plan->is_default)<span class="plan__tag">Most popular</span>@endif
                            <h3>{{ $plan->display_name }}</h3>
                            @if ($plan->description)<p>{{ $plan->description }}</p>@endif
                            <div class="plan__price">
                                @if ($plan->isTrial())
                                    <b>Free</b><span>for {{ $plan->trialDays() }} days</span>
                                @elseif ((float) $plan->price === 0.0)
                                    <b>Free</b>
                                @else
                                    <small>{{ $plan->currency }}</small><b>{{ number_format((float) $plan->price, (float) $plan->price == floor((float) $plan->price) ? 0 : 2) }}</b><span>/ {{ $plan->billing_interval === 'yearly' ? 'year' : 'month' }}</span>
                                @endif
                            </div>
                            @if ($plan->features['savings'] ?? null)<p class="plan__save">{{ $plan->features['savings'] }}</p>@endif
                            <ul>
                                <li>{!! $check !!} {{ $limit($plan->whatsapp_numbers_limit, 'WhatsApp number') }}</li>
                                <li>{!! $check !!} {{ $limit($plan->messages_limit, 'message', ' / month') }}</li>
                                <li>{!! $check !!} {{ $limit($plan->contacts_limit, 'contact') }}</li>
                                <li>{!! $check !!} {{ $limit($plan->users_limit, 'team member') }}</li>
                                <li>{!! $check !!} {{ $limit($plan->otp_limit, 'OTP code', ' / month') }}</li>
                            </ul>
                            <a class="btn {{ $plan->is_default ? 'btn--primary' : 'btn--ghost' }}" href="{{ route('register') }}">{{ $trial ? 'Start free trial' : 'Get started' }}</a>
                        </article>
                    @endforeach
                </div>
            @else
                <div class="plan plan--featured plan--solo" data-reveal>
                    <span class="plan__tag">Early access</span>
                    <h3>Start free today</h3>
                    <p>Every feature is included while we onboard our first businesses: unlimited numbers, campaigns, team inbox, OTP API and webhooks.</p>
                    <a class="btn btn--primary btn--lg" href="{{ route('register') }}">Create free account</a>
                </div>
            @endif

            <div class="meta-fees" data-reveal>
                <h3>How WhatsApp's own fees work</h3>
                <div class="meta-fees__grid">
                    <div><b>Free</b><span>Replies within 24 hours of a customer's message</span></div>
                    <div><b>Per message</b><span>Marketing, utility and authentication templates, priced by Meta per country</span></div>
                    <div><b>Your card</b><span>Meta bills your WhatsApp Business account directly. WatNexus never adds a markup</span></div>
                </div>
                <a href="{{ route('whatsapp-pricing') }}">See current rates, what's free and a cost calculator →</a>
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
                @foreach ($faqs as $faq)
                    <details>
                        <summary>{{ $faq['q'] }}</summary>
                        <p>{{ $faq['a'] }}</p>
                    </details>
                @endforeach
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
