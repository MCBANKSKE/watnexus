@php
    $company = auth()->user()?->activeCompany();
    $state = $company ? rescue(fn () => app(\App\Services\Billing\BillingService::class)->state($company), null, false) : null;
    $show = $state && ! request()->routeIs('filament.admin.pages.billing') && (
        in_array($state['status'], ['expired', 'none'], true)
        || ($state['status'] === 'trialing' && $state['days_left'] <= 3)
        || ($state['status'] === 'active' && $state['days_left'] <= 3)
    );
    $danger = $state && in_array($state['status'], ['expired', 'none'], true);
    $paused = ($state && ! $show && ! $danger && ! request()->routeIs('filament.admin.pages.billing'))
        ? rescue(fn () => app(\App\Services\Billing\BillingService::class)->pausedNumbers($company)->count(), 0, false)
        : 0;
    if ($paused) {
        $show = $danger = true;
    }
@endphp
@if ($show)
    <div role="status" style="display: flex; flex-wrap: wrap; gap: .75rem; align-items: center; justify-content: center; padding: .55rem 1rem; background: {{ $danger ? '#dc2626' : '#0f766e' }}; color: #fff; font-weight: 600; font-size: .88rem; text-align: center;">
        <span>
            @if ($paused)
                {{ $paused }} WhatsApp {{ \Illuminate\Support\Str::plural('number', $paused) }} {{ $paused === 1 ? 'is' : 'are' }} paused: your {{ $state['plan']?->display_name }} plan includes {{ $state['plan']?->whatsapp_numbers_limit }}. Upgrade or choose which numbers to use.
            @elseif ($state['status'] === 'expired')
                {{ $state['plan']?->isTrial() ? 'Your free trial has ended.' : 'Your plan has ended.' }} Messages are paused until you pay.
            @elseif ($state['status'] === 'none')
                Choose a plan to start sending messages.
            @elseif ($state['status'] === 'trialing')
                Your free trial ends in {{ $state['days_left'] }} {{ \Illuminate\Support\Str::plural('day', $state['days_left']) }}.
            @else
                Your plan ends in {{ $state['days_left'] }} {{ \Illuminate\Support\Str::plural('day', $state['days_left']) }}.
            @endif
        </span>
        @if (auth()->user()?->canManageCompany())
        <a href="{{ \App\Filament\Pages\Billing::getUrl() }}" style="background: #fff; color: {{ $danger ? '#b91c1c' : '#0f766e' }}; padding: .3rem .8rem; border-radius: .5rem; text-decoration: none;">{{ $paused ? 'Open Billing' : 'Pay with M-Pesa' }}</a>
        @else
        <span style="opacity:.9">Ask your company admin to renew.</span>
        @endif
    </div>
@endif
