@extends('layouts.site')

@section('title', 'WhatsApp API Pricing Kenya — Cost per Message | WatNexus')
@section('description', 'WhatsApp Business API prices per message in Kenya and Africa: marketing, utility and authentication rates in KES, what is free, and a monthly cost calculator.')
@section('keywords', 'WhatsApp Business API pricing, WhatsApp API pricing Kenya, WhatsApp message cost Kenya, WhatsApp marketing message price, WhatsApp authentication message price, WhatsApp utility message price, WhatsApp cost per message KES, WhatsApp conversation pricing, Meta WhatsApp fees, WhatsApp pricing calculator, WhatsApp pricing Africa')

@php
    use App\Support\WhatsAppPricing;
    $categories = config('whatsapp_pricing.categories');
    $markets = WhatsAppPricing::markets();
    $kes = (float) config('whatsapp_pricing.display_rates.KES', 0);
    $updated = \Illuminate\Support\Carbon::parse(config('whatsapp_pricing.updated'))->format('j F Y');
    $source = config('whatsapp_pricing.source_url');
    $firstMarket = array_key_first($markets);
@endphp

@php
    $faqs = [
        ['q' => 'Why doesn\'t WatNexus charge me for messages?', 'a' => 'WatNexus is a Meta Tech Provider. Meta bills each business directly for its own messages, so you always pay Meta\'s exact price and can see every charge in your Meta billing.'],
        ['q' => 'What happens if I don\'t add a payment method?', 'a' => 'Your number can still receive messages and you can reply within 24 hours, but campaigns, OTP codes and notifications fail with a payment error (code 131042). WatNexus shows a warning on your dashboard when this happens.'],
        ['q' => 'Am I charged for messages that fail?', 'a' => 'No. Meta only charges for template messages that are delivered to the customer\'s phone.'],
        ['q' => 'Can I pay Meta with M-Pesa?', 'a' => 'Not at the moment. Meta accepts debit and credit cards in Kenya. Many banks issue virtual Visa cards that you can top up from M-Pesa.'],
        ['q' => 'How do I know what a campaign will cost?', 'a' => 'WatNexus shows an estimate of Meta\'s charges while you build a campaign and again before you press Send now, based on the template category and where your recipients are.'],
    ];
@endphp

@push('schema'){!! \App\Support\Seo::json(\App\Support\Seo::faq($faqs)) !!}@endpush
@push('schema'){!! \App\Support\Seo::json(\App\Support\Seo::breadcrumbs([['Home', '/'], ['WhatsApp pricing', '/whatsapp-pricing']])) !!}@endpush

@section('content')
    <section class="hero hero--page">
        <div class="wrap" data-reveal>
            <span class="eyebrow"><i></i> Pricing guide</span>
            <h1>What does WhatsApp messaging <em>really cost?</em></h1>
            <p class="lead">There are two separate costs: your WatNexus plan, and WhatsApp's own per-message fee, which Meta bills to your WhatsApp Business account directly. WatNexus never adds a markup to Meta's fees.</p>
        </div>
    </section>

    <section class="section section--tight">
        <div class="wrap">
            <div class="pay-split" data-reveal>
                <article class="card">
                    <span class="pay-split__tag">You pay WatNexus</span>
                    <h3>The platform</h3>
                    <p>Your plan covers the dashboard, team inbox, campaigns, contacts, OTP API and webhooks.</p>
                    <a class="text-link" href="{{ route('home') }}#pricing">See WatNexus plans →</a>
                </article>
                <article class="card">
                    <span class="pay-split__tag pay-split__tag--meta">You pay Meta</span>
                    <h3>The messages</h3>
                    <p>Meta charges per delivered template message (campaigns, OTPs, alerts), based on the category and your customer's country. Meta bills the card on your WhatsApp Business account.</p>
                    <a class="text-link" href="#payment-method">How to add a payment method →</a>
                </article>
            </div>
        </div>
    </section>

    <section class="section section--soft" id="free">
        <div class="wrap">
            <div class="section-head" data-reveal>
                <span class="kicker">Free</span>
                <h2>What you don't pay for</h2>
            </div>
            <div class="usecases usecases--3" data-reveal>
                <div class="usecase"><b>💬 Replies within 24 hours</b><span>When a customer messages you, every reply you send in the next 24 hours is free, text, photos and documents included.</span></div>
                <div class="usecase"><b>📦 Utility messages in an open chat</b><span>Order and delivery updates sent while that 24-hour window is open are free too.</span></div>
                <div class="usecase"><b>📥 Receiving messages</b><span>Customers messaging you never costs you anything, and failed or undelivered messages are not charged.</span></div>
            </div>
        </div>
    </section>

    <section class="section" id="rates">
        <div class="wrap">
            <div class="section-head" data-reveal>
                <span class="kicker">Meta's rates</span>
                <h2>Price per message</h2>
                <p>Charged by Meta only when a template message is delivered. The price depends on your customer's country, not yours.</p>
            </div>

            @foreach ($markets as $key => $market)
                <div class="rate-table" data-reveal>
                    <div class="rate-table__head">
                        <h3>{{ $market['label'] }}</h3>
                        @if (! empty($market['note']))<p>{{ $market['note'] }}</p>@endif
                    </div>
                    <table>
                        <thead><tr><th scope="col">Category</th><th scope="col">Used for</th><th scope="col">Per message</th>@if ($kes)<th scope="col">≈ KES</th>@endif<th scope="col">Per 1,000</th></tr></thead>
                        <tbody>
                            @foreach ($categories as $cat => $info)
                                @php $rate = $market['rates'][$cat] ?? null; @endphp
                                <tr>
                                    <th scope="row">{{ $info['label'] }}</th>
                                    <td>{{ $info['example'] }}</td>
                                    <td><b>{{ $rate !== null ? '$'.rtrim(rtrim(number_format($rate, 4), '0'), '.') : '—' }}</b></td>
                                    @if ($kes)<td>{{ $rate !== null ? number_format($rate * $kes, 2) : '—' }}</td>@endif
                                    <td>{{ $rate !== null ? '$'.number_format($rate * 1000, 2) : '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endforeach

            <p class="rate-note" data-reveal>Rates last checked {{ $updated }}. Meta updates prices every quarter and has different rates for other countries; the <a href="{{ $source }}" target="_blank" rel="noopener">official Meta rate card</a> is always the final word. @if ($kes) KES amounts are approximate (about KES {{ number_format($kes) }} per US dollar); Meta bills in your account's currency. @endif</p>
        </div>
    </section>

    @if ($firstMarket)
        @php $r = $markets[$firstMarket]['rates']; @endphp
        <section class="section section--soft" id="calculator">
            <div class="wrap">
                <div class="section-head" data-reveal>
                    <span class="kicker">Calculator</span>
                    <h2>Estimate your monthly Meta bill</h2>
                    <p>For customers in {{ $markets[$firstMarket]['label'] }}. Replies within 24 hours are free, so only count messages you start.</p>
                </div>
                <div class="calc" data-cost-calc data-kes="{{ $kes }}" data-reveal>
                    <div class="calc__inputs">
                        @foreach ($categories as $cat => $info)
                            <label>
                                <span>{{ $info['label'] }} messages / month <small>${{ rtrim(rtrim(number_format($r[$cat] ?? 0, 4), '0'), '.') }} each</small></span>
                                <input type="number" min="0" step="100" inputmode="numeric" value="{{ ['marketing' => 2000, 'utility' => 3000, 'authentication' => 1000][$cat] ?? 0 }}" data-rate="{{ $r[$cat] ?? 0 }}">
                            </label>
                        @endforeach
                    </div>
                    <div class="calc__result" aria-live="polite">
                        <small>Estimated Meta charges</small>
                        <b data-total-usd>$0.00</b>
                        @if ($kes)<span data-total-kes>≈ KES 0</span>@endif
                        <p>per month, billed by Meta to your WhatsApp Business account. Your WatNexus plan is separate.</p>
                    </div>
                </div>
            </div>
        </section>
    @endif

    <section class="section" id="payment-method">
        <div class="wrap narrow" data-reveal>
            <div class="section-head">
                <span class="kicker">Setup</span>
                <h2>Add a payment method in WhatsApp Manager</h2>
                <p>Without one, Meta blocks campaigns, OTPs and alerts. Replies to customers still work. It takes about two minutes.</p>
            </div>
            <ol class="howto">
                <li><b>Open Meta Business Suite billing.</b> Go to <a href="{{ config('whatsapp_pricing.billing_url') }}" target="_blank" rel="noopener">Billing &amp; payments</a> and sign in with the Facebook account you used to connect WhatsApp.</li>
                <li><b>Pick your WhatsApp Business account.</b> Choose the account you connected to WatNexus (it has your business name).</li>
                <li><b>Add a payment method.</b> Add a debit or credit card (Visa or Mastercard) and confirm your country and currency.</li>
                <li><b>Mark it done in WatNexus.</b> Back on your dashboard, click <em>I've added it</em> on the getting-started checklist.</li>
            </ol>
        </div>
    </section>

    <section class="section section--soft" id="pricing-faq">
        <div class="wrap">
            <div class="section-head" data-reveal>
                <span class="kicker">FAQ</span>
                <h2>Pricing questions</h2>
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

    <section class="wrap" data-reveal>
        <div class="cta">
            <h2>Ready to message your customers on WhatsApp?</h2>
            <p>Create your account, connect your number and see your cost estimate before every campaign.</p>
            <div class="cta__ctas">
                <a class="btn btn--primary btn--lg" href="{{ route('register') }}">Create free account</a>
                <a class="btn btn--ghost btn--lg" href="{{ route('docs.show', 'whatsapp-costs') }}">Read the billing guide</a>
            </div>
        </div>
    </section>
@endsection
