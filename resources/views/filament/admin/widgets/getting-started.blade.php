<x-filament-widgets::widget>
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
                            <div style="font-size: .85rem; opacity: .7;">{{ $step['description'] }}</div>
                        </div>
                    </div>
                    @unless ($step['done'])
                        <x-filament::button tag="a" :href="$step['url']" size="sm" color="gray">
                            {{ $step['action'] }}
                        </x-filament::button>
                    @endunless
                </div>
            @endforeach
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
