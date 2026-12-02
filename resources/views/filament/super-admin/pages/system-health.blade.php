<x-filament-panels::page>
    @php
        $colors = ['ok' => 'rgb(22 163 74)', 'warning' => 'rgb(217 119 6)', 'failed' => 'rgb(220 38 38)'];
        $icons = ['ok' => 'heroicon-s-check-circle', 'warning' => 'heroicon-s-exclamation-triangle', 'failed' => 'heroicon-s-x-circle'];
    @endphp

    <x-filament::section>
        <x-slot name="heading">
            @if ($failedCount)
                {{ $failedCount }} problem(s) and {{ $warningCount }} warning(s)
            @elseif ($warningCount)
                Working, with {{ $warningCount }} warning(s)
            @else
                Everything looks good
            @endif
        </x-slot>
        <x-slot name="description">
            {{ $online ? 'Full check including Meta credentials and the public webhook URL.' : 'Quick check (no calls to Meta). Use “Run full check” to also verify Meta and the webhook.' }}
            Same checks as <code>php artisan watnexus:check</code>.
        </x-slot>

        <div style="display: grid; gap: 1.25rem;">
            @foreach ($sections as $section => $items)
                <div>
                    <div style="font-weight: 600; margin-bottom: .4rem;">{{ $section }}</div>
                    <div style="display: grid; gap: .45rem;">
                        @foreach ($items as $item)
                            <div style="display: flex; gap: .6rem; align-items: flex-start;">
                                <x-filament::icon :icon="$icons[$item['status']]" style="width: 1.15rem; height: 1.15rem; flex-shrink: 0; margin-top: .15rem; color: {{ $colors[$item['status']] }};" />
                                <div>
                                    <div>{{ $item['label'] }}</div>
                                    @if ($item['fix'])
                                        <div style="font-size: .85rem; opacity: .7;">→ {{ $item['fix'] }}</div>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">Failed background jobs ({{ $failedJobs->count() }})</x-slot>
        <x-slot name="description">
            Messages, campaigns and webhooks that crashed. {{ $pendingJobs !== null ? $pendingJobs.' job(s) waiting in the queue.' : '' }}
        </x-slot>

        @if ($failedJobs->isEmpty())
            <p style="opacity: .7;">No failed jobs.</p>
        @else
            <div style="overflow-x: auto;">
                <table style="width: 100%; font-size: .88rem; border-collapse: collapse;">
                    <thead>
                        <tr style="text-align: left; opacity: .7;">
                            <th style="padding: .4rem .6rem;">Job</th>
                            <th style="padding: .4rem .6rem;">Failed</th>
                            <th style="padding: .4rem .6rem;">Error</th>
                            <th style="padding: .4rem .6rem;"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($failedJobs as $job)
                            <tr style="border-top: 1px solid rgba(127,127,127,.2); vertical-align: top;">
                                <td style="padding: .5rem .6rem; font-weight: 600;">{{ $job['job'] }}</td>
                                <td style="padding: .5rem .6rem; white-space: nowrap;">{{ \Illuminate\Support\Carbon::parse($job['failed_at'])->diffForHumans() }}</td>
                                <td style="padding: .5rem .6rem; font-family: monospace; font-size: .8rem;">{{ $job['error'] }}</td>
                                <td style="padding: .5rem .6rem; white-space: nowrap;">
                                    <x-filament::button size="xs" color="warning" wire:click="retryJob('{{ $job['uuid'] }}')">Retry</x-filament::button>
                                    <x-filament::button size="xs" color="gray" wire:click="forgetJob('{{ $job['uuid'] }}')">Delete</x-filament::button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
