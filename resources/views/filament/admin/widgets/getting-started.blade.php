<x-filament-widgets::widget>
    @if ($paymentProblems > 0)
        <div role="alert" style="margin-bottom: 1rem; padding: 1rem 1.25rem; border-radius: .75rem; background: rgba(220, 38, 38, .1); border: 1px solid rgba(220, 38, 38, .35); display: flex; gap: 1rem; align-items: center; flex-wrap: wrap;">
            <x-filament::icon icon="heroicon-o-credit-card" style="width: 1.6rem; height: 1.6rem; color: rgb(220 38 38); flex-shrink: 0;" />
            <div style="flex: 1 1 20rem;">
                <div style="font-weight: 700; color: rgb(185 28 28);">Payment problem: Meta rejected {{ number_format($paymentProblems) }} {{ $paymentProblems === 1 ? 'message' : 'messages' }} this week</div>
                <div style="font-size: .88rem; opacity: .85;">Your WhatsApp Business account has no valid payment method, so campaigns, OTPs and alerts fail (error 131042). Add or fix the card in Meta billing, then resend.</div>
            </div>
            <x-filament::button tag="a" :href="$billingUrl" target="_blank" color="danger" size="sm" icon="heroicon-o-arrow-top-right-on-square">Fix in Meta billing</x-filament::button>
        </div>
    @endif

    <x-filament::section>
        <x-slot name="heading">Getting started</x-slot>
        <x-slot name="description">{{ $completed }} of {{ count($steps) }} steps complete</x-slot>

        <div style="display: grid; gap: .75rem;">
            @foreach ($steps as $step)
                <div style="display: flex; align-items: center; gap: .9rem; justify-content: space-between; flex-wrap: wrap;">
                    <div style="display: flex; align-items: flex-start; gap: .75rem; min-width: 0; flex: 1 1 18rem;">
                        @if ($step['done'])
                            <x-filament::icon icon="heroicon-s-check-circle" style="width: 1.4rem; height: 1.4rem; color: rgb(22 163 74); flex-shrink: 0;" />
                        @else
                            <x-filament::icon icon="heroicon-o-ellipsis-horizontal-circle" style="width: 1.4rem; height: 1.4rem; color: rgb(156 163 175); flex-shrink: 0;" />
                        @endif
                        <div>
                            <div style="font-weight: 600; {{ $step['done'] ? 'text-decoration: line-through; opacity: .6;' : '' }}">{{ $step['title'] }}</div>
                            <div style="font-size: .85rem; opacity: .7;">
                                {{ $step['description'] }}
                                @if (! empty($step['help']) && ! $step['done'])
                                    <a href="{{ $step['help'] }}" target="_blank" style="text-decoration: underline;">How?</a>
                                @endif
                            </div>
                        </div>
                    </div>
                    @unless ($step['done'])
                        <div style="display: flex; gap: .5rem; flex-wrap: wrap;">
                            <x-filament::button tag="a" :href="$step['url']" size="sm" color="gray" :target="! empty($step['external']) ? '_blank' : null">
                                {{ $step['action'] }}
                            </x-filament::button>
                            @if (($step['key'] ?? null) === 'payment')
                                <x-filament::button size="sm" color="success" wire:click="confirmPaymentMethod">I've added it</x-filament::button>
                            @endif
                        </div>
                    @endunless
                </div>
            @endforeach
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
