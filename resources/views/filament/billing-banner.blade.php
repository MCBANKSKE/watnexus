@php
    $company = auth()->user()?->activeCompany();
    $state = $company ? rescue(fn () => app(\App\Services\Billing\BillingService::class)->state($company), null, false) : null;
    $show = $state && ! request()->routeIs('filament.admin.pages.billing') && (
        in_array($state['status'], ['expired', 'none'], true)
        || ($state['status'] === 'trialing' && $state['days_left'] <= 3)
        || ($state['status'] === 'active' && $state['days_left'] <= 3)
    );
    $danger = $state && in_array($state['status'], ['expired', 'none'], true);
@endphp
@if ($show)
    <div role="status" style="display: flex; flex-wrap: wrap; gap: .75rem; align-items: center; justify-content: center; padding: .55rem 1rem; background: {{ $danger ? '#dc2626' : '#0f766e' }}; color: #fff; font-weight: 600; font-size: .88rem; text-align: center;">
        <span>
            @if ($state['status'] === 'expired')
                {{ $state['plan']?->isTrial() ? 'Your free trial has ended.' : 'Your plan has ended.' }} Messages are paused until you pay.
            @elseif ($state['status'] === 'none')
                Choose a plan to start sending messages.
            @elseif ($state['status'] === 'trialing')
                Your free trial ends in {{ $state['days_left'] }} {{ \Illuminate\Support\Str::plural('day', $state['days_left']) }}.
            @else
                Your plan ends in {{ $state['days_left'] }} {{ \Illuminate\Support\Str::plural('day', $state['days_left']) }}.
            @endif
        </span>
        <a href="{{ \App\Filament\Pages\Billing::getUrl() }}" style="background: #fff; color: {{ $danger ? '#b91c1c' : '#0f766e' }}; padding: .3rem .8rem; border-radius: .5rem; text-decoration: none;">Pay with M-Pesa</a>
    </div>
@endif
