<x-filament-panels::page>
    @php
        $state = $this->state;
        $plan = $state['plan'];
        $renew = $this->renewPlan;
        $pending = $this->pendingPayment;
        $paybill = $this->paybillNumber();
        $ready = $this->mpesaReady();
        $statusLabel = match ($state['status']) {
            'trialing' => 'Trial',
            'active' => 'Active',
            'expired' => 'Ended',
            default => 'No plan',
        };
    @endphp

    {{-- Status --}}
    <div class="bl-status bl-status--{{ $state['status'] }}">
        <div>
            <p class="bl-eyebrow">Current plan</p>
            <h2 class="bl-plan">{{ $plan?->display_name ?? 'No plan yet' }} <span class="bl-pill">{{ $statusLabel }}</span></h2>
            <p class="bl-sub">
                @if ($state['status'] === 'trialing')
                    Your free trial ends {{ $state['ends_at']?->format('l, j M Y \a\t H:i') }} — {{ $state['days_left'] }} {{ \Illuminate\Support\Str::plural('day', $state['days_left']) }} left. Pay any time; the remaining trial days are added to your plan.
                @elseif ($state['status'] === 'active')
                    Paid until {{ $state['ends_at']?->format('l, j M Y') }} ({{ $state['days_left'] }} {{ \Illuminate\Support\Str::plural('day', $state['days_left']) }} left). Paying again adds another {{ $plan?->billing_interval === 'yearly' ? 'year' : 'month' }}.
                @elseif ($state['status'] === 'expired')
                    Ended {{ $state['ends_at']?->format('j M Y') }}. Sending messages is paused until you pay — your contacts, chats and templates are safe.
                @else
                    Choose a plan below to start sending.
                @endif
            </p>
        </div>
        <div class="bl-balance">
            <p class="bl-eyebrow">Credit</p>
            <strong>KES {{ number_format($state['balance']) }}</strong>
            <span>Extra or partial payments are kept here and used for your next period.</span>
        </div>
    </div>

    @if ($pending)
        <div class="bl-waiting" wire:poll.4s="checkPayment">
            <span class="bl-spinner" aria-hidden="true"></span>
            <div>
                <strong>Waiting for your M-Pesa PIN…</strong>
                <p>We sent a prompt for KES {{ number_format((float) $pending->amount) }} to {{ $pending->phone }}. Enter your PIN on your phone; this page updates automatically.</p>
                <p class="bl-muted">No prompt? Pay via Paybill below with account number <strong>{{ $state['account'] }}</strong> — it will be matched automatically. <button type="button" class="bl-link" wire:click="stopWaiting">Stop waiting</button></p>
            </div>
        </div>
    @endif

    {{-- Plans --}}
    <x-filament::section>
        <x-slot name="heading">Pay with M-Pesa</x-slot>
        <x-slot name="description">Get a PIN prompt on your phone, or pay from the M-Pesa menu with the Paybill details below.</x-slot>

        @unless ($ready)
            <div class="bl-alert">M-Pesa prompts are not switched on yet. You can still pay via Paybill below.</div>
        @endunless

        <label class="bl-phone">
            <span>M-Pesa phone number</span>
            <input type="tel" wire:model="phone" placeholder="0712 345 678" autocomplete="tel" inputmode="tel">
        </label>

        <div class="bl-plans">
            @foreach ($this->plans as $p)
                @php $due = $this->amountDue($p); $isCurrent = $plan?->id === $p->id && $state['status'] === 'active'; @endphp
                <div @class(['bl-card', 'bl-card--current' => $isCurrent, 'bl-card--featured' => $p->is_default])>
                    @if ($p->is_default)<span class="bl-tag">Most popular</span>@endif
                    <h3>{{ $p->display_name }}</h3>
                    <p class="bl-price">KES {{ number_format((float) $p->price) }} <small>/ {{ $p->billing_interval === 'yearly' ? 'year' : 'month' }}</small></p>
                    @if ($p->features['savings'] ?? null)<p class="bl-save">{{ $p->features['savings'] }}</p>@endif
                    <ul>
                        <li>{{ $p->whatsapp_numbers_limit ?? 'Unlimited' }} WhatsApp {{ \Illuminate\Support\Str::plural('number', $p->whatsapp_numbers_limit ?? 2) }}</li>
                        <li>{{ $p->users_limit ?? 'Unlimited' }} team {{ \Illuminate\Support\Str::plural('member', $p->users_limit ?? 2) }}</li>
                        <li>{{ $p->contacts_limit ? number_format($p->contacts_limit) : 'Unlimited' }} contacts</li>
                        <li>Campaigns, shared inbox &amp; OTP API</li>
                    </ul>
                    @if ($over = $this->overLimits($p))
                        <div class="bl-over">
                            <strong>Smaller than what you use</strong>
                            @foreach ($over as $key => $line)
                                <span>{{ $line }}</span>
                            @endforeach
                            @if (isset($over['numbers']))
                                <span>Only {{ $p->whatsapp_numbers_limit }} will keep sending — <a href="#bl-numbers" class="bl-link">choose which</a>.</span>
                            @endif
                            @if (isset($over['contacts']))
                                <span>Your contacts are kept, but you can't add new ones.</span>
                            @endif
                        </div>
                    @endif
                    <x-filament::button
                        wire:click="pay({{ $p->id }})"
                        wire:loading.attr="disabled"
                        wire:target="pay({{ $p->id }})"
                        :disabled="(bool) $pending"
                        :color="$p->is_default ? 'primary' : 'gray'"
                        class="bl-pay"
                    >
                        @if ($due === 0)
                            Activate with credit
                        @else
                            {{ $isCurrent ? 'Renew' : 'Pay' }} KES {{ number_format($due) }}
                        @endif
                    </x-filament::button>
                    @if ($due > 0 && $due < (float) $p->price)
                        <p class="bl-muted">KES {{ number_format($state['balance']) }} credit applied.</p>
                    @endif
                </div>
            @endforeach
        </div>
    </x-filament::section>

    {{-- Numbers on smaller plans --}}
    @if ($this->smallestNumberLimit !== null && $this->numbers->count() > $this->smallestNumberLimit)
        <x-filament::section id="bl-numbers">
            <x-slot name="heading">WhatsApp numbers in your plan</x-slot>
            <x-slot name="description">
                You have {{ $this->numbers->count() }} connected numbers.
                @if ($plan?->whatsapp_numbers_limit !== null && ! $plan->isTrial())
                    Your {{ $plan->display_name }} plan includes {{ $plan->whatsapp_numbers_limit }}; the others are paused and can't send until you upgrade.
                @else
                    If you choose a plan with fewer numbers, the ones you tick here keep sending and the others are paused.
                @endif
            </x-slot>

            @if ($this->pausedNumberIds)
                <div class="bl-alert">{{ count($this->pausedNumberIds) }} {{ \Illuminate\Support\Str::plural('number', count($this->pausedNumberIds)) }} paused by your plan limit. Messages from {{ count($this->pausedNumberIds) === 1 ? 'it' : 'them' }}, including chat replies, campaigns and OTPs, are blocked.</div>
            @endif

            <div class="bl-numbers">
                @foreach ($this->numbers as $n)
                    <label class="bl-number">
                        <input type="checkbox" value="{{ $n->id }}" wire:model="keepNumbers">
                        <span>
                            <strong>{{ $n->phone_number }}</strong>
                            <small>{{ $n->display_name ?: '—' }}{{ $n->is_default ? ' · default' : '' }}</small>
                        </span>
                        @if (in_array($n->id, $this->pausedNumberIds, true))
                            <span class="bl-badge bl-badge--failed">Paused</span>
                        @else
                            <span class="bl-badge bl-badge--paid">Sending</span>
                        @endif
                    </label>
                @endforeach
            </div>
            <p class="bl-muted" style="margin-top: .6rem;">Untick the numbers you can do without. If more are ticked than your plan includes, the default number counts first, then the oldest.</p>
            <div style="margin-top: 1rem;">
                <x-filament::button color="gray" wire:click="saveNumbers" wire:target="saveNumbers">Save numbers</x-filament::button>
            </div>
        </x-filament::section>
    @endif

    {{-- Paybill --}}
    <x-filament::section>
        <x-slot name="heading">Pay via Paybill</x-slot>
        <x-slot name="description">Works even without the prompt. Payments are matched to your account automatically within seconds.</x-slot>

        <div class="bl-paybill">
            <ol>
                <li>Open M-Pesa → <strong>Lipa na M-Pesa</strong> → <strong>Pay Bill</strong></li>
                <li>Business number: <strong class="bl-code" x-data x-on:click="navigator.clipboard?.writeText('{{ $paybill }}')" title="Click to copy">{{ $paybill }}</strong></li>
                <li>Account number: <strong class="bl-code" x-data x-on:click="navigator.clipboard?.writeText('{{ $state['account'] }}')" title="Click to copy">{{ $state['account'] }}</strong></li>
                <li>Amount: the plan price, e.g. <strong>KES {{ number_format((float) ($renew?->price ?? 2500)) }}</strong>{{ $renew ? ' for '.$renew->display_name : '' }}</li>
                <li>Enter your PIN and confirm.</li>
            </ol>
            <div class="bl-renews">
                <p><strong>Paybill payments pay for:</strong></p>
                <div class="bl-chips">
                    @foreach ($this->plans as $p)
                        <button type="button" wire:click="choosePlan({{ $p->id }})" @class(['bl-chip', 'bl-chip--on' => $renew?->id === $p->id])>
                            {{ $p->display_name }} · KES {{ number_format((float) $p->price) }}
                        </button>
                    @endforeach
                </div>
                @unless (data_get(auth()->user()?->activeCompany()?->settings, 'billing_plan_id'))
                    <p class="bl-muted">Not chosen? The amount decides: KES {{ number_format((float) ($this->plans->first()?->price ?? 2500)) }} buys {{ $this->plans->first()?->display_name }}, KES {{ number_format((float) ($this->plans->firstWhere('is_default', true)?->price ?? 5000)) }} buys {{ $this->plans->firstWhere('is_default', true)?->display_name }}, and so on.</p>
                @endunless
                <p class="bl-muted">Paying less keeps the money as credit until it adds up to the plan price; paying more carries the extra forward.</p>
            </div>
        </div>
    </x-filament::section>

    <div class="bl-two">
        {{-- Usage --}}
        <x-filament::section>
            <x-slot name="heading">Usage</x-slot>
            <div class="bl-usage">
                @foreach ($this->usage as $row)
                    @php $pct = $row['limit'] ? min(100, round($row['used'] / max(1, $row['limit']) * 100)) : 0; @endphp
                    <div>
                        <div class="bl-usage__row"><span>{{ $row['label'] }}</span><span>{{ number_format($row['used']) }} / {{ $row['limit'] ? number_format($row['limit']) : '∞' }}</span></div>
                        <div class="bl-meter"><span style="width: {{ $pct }}%" @class(['bl-meter--full' => $pct >= 90])></span></div>
                    </div>
                @endforeach
            </div>
            <p class="bl-muted" style="margin-top: .75rem;">Message charges from Meta are billed to your own card in WhatsApp Manager. <a class="bl-link" href="{{ route('whatsapp-pricing') }}" target="_blank">How Meta pricing works</a></p>
        </x-filament::section>

        {{-- History --}}
        <x-filament::section>
            <x-slot name="heading">Payments</x-slot>
            @if ($this->payments->isEmpty())
                <p class="bl-muted">No payments yet.</p>
            @else
                <div class="bl-table-wrap">
                    <table class="bl-table">
                        <thead><tr><th>Date</th><th>Amount</th><th>Method</th><th>Receipt</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($this->payments as $payment)
                                <tr>
                                    <td>{{ $payment->created_at->format('j M Y H:i') }}</td>
                                    <td>KES {{ number_format((float) $payment->amount) }}</td>
                                    <td>{{ ['stk' => 'Phone prompt', 'paybill' => 'Paybill', 'manual' => 'Recorded'][$payment->method] ?? $payment->method }}</td>
                                    <td>{{ $payment->receipt_number ?? '—' }}</td>
                                    <td><span class="bl-badge bl-badge--{{ $payment->status }}">{{ ucfirst($payment->status) }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>
    </div>

    <style>
        .bl-status { display: flex; justify-content: space-between; gap: 1.5rem; flex-wrap: wrap; padding: 1.25rem 1.5rem; border-radius: .9rem; background: linear-gradient(135deg, rgba(37, 211, 102, .12), rgba(37, 211, 102, .03)); border: 1px solid rgba(37, 211, 102, .25); }
        .bl-status--expired, .bl-status--none { background: linear-gradient(135deg, rgba(239, 68, 68, .12), rgba(239, 68, 68, .03)); border-color: rgba(239, 68, 68, .3); }
        .bl-status--trialing { background: linear-gradient(135deg, rgba(249, 154, 26, .14), rgba(249, 154, 26, .03)); border-color: rgba(249, 154, 26, .3); }
        .bl-eyebrow { margin: 0; font-size: .72rem; font-weight: 700; letter-spacing: .07em; text-transform: uppercase; opacity: .6; }
        .bl-plan { margin: .2rem 0 .35rem; font-size: 1.4rem; font-weight: 700; display: flex; align-items: center; gap: .6rem; flex-wrap: wrap; }
        .bl-pill { font-size: .72rem; font-weight: 700; padding: .2rem .6rem; border-radius: 999px; background: rgba(127, 127, 127, .15); }
        .bl-sub { margin: 0; max-width: 60ch; font-size: .9rem; opacity: .85; }
        .bl-balance { display: grid; gap: .15rem; min-width: 190px; }
        .bl-balance strong { font-size: 1.4rem; }
        .bl-balance span { font-size: .78rem; opacity: .7; max-width: 26ch; }
        .bl-waiting { display: flex; gap: 1rem; align-items: flex-start; padding: 1rem 1.25rem; border-radius: .9rem; background: rgba(59, 130, 246, .1); border: 1px solid rgba(59, 130, 246, .3); }
        .bl-waiting p { margin: .25rem 0 0; font-size: .88rem; }
        .bl-spinner { flex: none; width: 22px; height: 22px; margin-top: 2px; border-radius: 50%; border: 3px solid rgba(59, 130, 246, .25); border-top-color: rgb(59, 130, 246); animation: bl-spin 0.9s linear infinite; }
        @keyframes bl-spin { to { transform: rotate(360deg); } }
        .bl-alert { margin-bottom: 1rem; padding: .7rem 1rem; border-radius: .7rem; background: rgba(245, 158, 11, .12); color: #92400e; font-size: .88rem; }
        .dark .bl-alert { color: #fcd34d; }
        .bl-phone { display: grid; gap: .35rem; max-width: 320px; margin-bottom: 1.25rem; font-weight: 600; font-size: .9rem; }
        .bl-phone input { border-radius: .5rem; border: 1px solid rgba(127, 127, 127, .35); padding: .55rem .75rem; background: transparent; font-weight: 400; }
        .bl-plans { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 1rem; }
        .bl-card { position: relative; display: flex; flex-direction: column; gap: .5rem; padding: 1.25rem; border-radius: .9rem; border: 1px solid rgba(127, 127, 127, .25); }
        .bl-card--featured { border-color: rgba(37, 211, 102, .6); box-shadow: 0 0 0 1px rgba(37, 211, 102, .35); }
        .bl-card--current { background: rgba(37, 211, 102, .06); }
        .bl-card h3 { margin: 0; font-size: 1.05rem; font-weight: 700; }
        .bl-tag { position: absolute; top: -.7rem; right: 1rem; font-size: .7rem; font-weight: 700; padding: .15rem .55rem; border-radius: 999px; background: #25d366; color: #053d1e; }
        .bl-price { margin: 0; font-size: 1.5rem; font-weight: 800; }
        .bl-price small { font-size: .8rem; font-weight: 500; opacity: .65; }
        .bl-save { margin: 0; font-size: .78rem; font-weight: 700; color: #15803d; }
        .dark .bl-save { color: #4ade80; }
        .bl-card ul { margin: .25rem 0 .5rem; padding: 0; list-style: none; display: grid; align-content: start; gap: .3rem; font-size: .85rem; flex: 1; }
        .bl-card li::before { content: '✓'; color: #25d366; font-weight: 700; margin-right: .45rem; }
        .bl-pay { width: 100%; }
        .bl-muted { margin: 0; font-size: .8rem; opacity: .7; }
        .bl-link { text-decoration: underline; font-weight: 600; }
        .bl-paybill { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 1.5rem; }
        .bl-paybill ol { margin: 0; padding-left: 1.2rem; display: grid; gap: .5rem; font-size: .92rem; list-style: decimal; }
        .bl-code { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 1.05rem; padding: .1rem .45rem; border-radius: .35rem; background: rgba(127, 127, 127, .14); cursor: copy; letter-spacing: .04em; }
        .bl-renews { display: grid; gap: .6rem; align-content: start; }
        .bl-renews p { margin: 0; font-size: .9rem; }
        .bl-chips { display: flex; flex-wrap: wrap; gap: .45rem; }
        .bl-chip { padding: .35rem .75rem; border-radius: 999px; border: 1px solid rgba(127, 127, 127, .35); font-size: .82rem; }
        .bl-chip--on { background: #25d366; border-color: #25d366; color: #053d1e; font-weight: 700; }
        .bl-two { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.6fr); gap: 1.5rem; align-items: start; }
        .bl-usage { display: grid; gap: 1rem; }
        .bl-usage__row { display: flex; justify-content: space-between; font-size: .88rem; margin-bottom: .35rem; }
        .bl-meter { height: 8px; border-radius: 999px; background: rgba(127, 127, 127, .18); overflow: hidden; }
        .bl-meter span { display: block; height: 100%; background: #25d366; border-radius: inherit; }
        .bl-meter .bl-meter--full { background: #ef4444; }
        .bl-table-wrap { overflow-x: auto; }
        .bl-table { width: 100%; border-collapse: collapse; font-size: .85rem; }
        .bl-table th { text-align: left; font-weight: 600; opacity: .65; padding: .4rem .5rem; border-bottom: 1px solid rgba(127, 127, 127, .25); white-space: nowrap; }
        .bl-table td { padding: .55rem .5rem; border-bottom: 1px solid rgba(127, 127, 127, .12); white-space: nowrap; }
        .bl-badge { font-size: .72rem; font-weight: 700; padding: .15rem .5rem; border-radius: 999px; background: rgba(127, 127, 127, .15); }
        .bl-badge--paid { background: rgba(37, 211, 102, .18); color: #15803d; }
        .bl-badge--failed, .bl-badge--cancelled { background: rgba(239, 68, 68, .14); color: #b91c1c; }
        .bl-badge--pending { background: rgba(59, 130, 246, .14); color: #1d4ed8; }
        .dark .bl-badge--paid { color: #4ade80; } .dark .bl-badge--failed, .dark .bl-badge--cancelled { color: #fca5a5; } .dark .bl-badge--pending { color: #93c5fd; }
        .bl-over { display: grid; gap: .2rem; padding: .6rem .75rem; border-radius: .6rem; background: rgba(245, 158, 11, .12); color: #92400e; font-size: .78rem; line-height: 1.4; }
        .dark .bl-over { color: #fcd34d; }
        .bl-numbers { display: grid; gap: .5rem; }
        .bl-number { display: flex; align-items: center; gap: .75rem; padding: .6rem .8rem; border-radius: .6rem; border: 1px solid rgba(127, 127, 127, .25); cursor: pointer; }
        .bl-number > span:nth-of-type(1) { display: grid; flex: 1; min-width: 0; }
        .bl-number small { opacity: .65; }
        .bl-number input { width: 1.05rem; height: 1.05rem; accent-color: #25d366; }
        @media (max-width: 900px) { .bl-paybill, .bl-two { grid-template-columns: minmax(0, 1fr); } }
    </style>
</x-filament-panels::page>
