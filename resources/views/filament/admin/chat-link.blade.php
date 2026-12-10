@php
    $greeting = 'Hi'.($company ? ' '.$company : '').', I\'d like to know more.';
    $plain = \App\Support\ChatLink::url($number);
    $withText = \App\Support\ChatLink::url($number, $greeting);
    $qr = \App\Support\ChatLink::qrDataUri($withText);
    $file = 'whatsapp-qr-'.preg_replace('/\D+/', '', (string) $number->phone_number).'.svg';
@endphp
<div x-data="{ copied: null, copy(text, key) { navigator.clipboard?.writeText(text); this.copied = key; setTimeout(() => this.copied = null, 1500) } }" style="display:grid;gap:1.25rem">
    @if ($qr)
        <div style="display:flex;flex-direction:column;align-items:center;gap:.75rem">
            <img src="{{ $qr }}" alt="WhatsApp QR code for {{ $number->phone_number }}" style="width:220px;height:220px;background:#fff;border-radius:16px;padding:8px">
            <x-filament::button tag="a" :href="$qr" :download="$file" size="sm" color="gray" icon="heroicon-o-arrow-down-tray">Download QR code</x-filament::button>
            <p style="font-size:.8rem;opacity:.7;text-align:center">Scanning opens WhatsApp with “{{ $greeting }}” ready to send.</p>
        </div>
    @endif

    @foreach ([['plain', 'Chat link', $plain], ['text', 'Link with a greeting', $withText]] as [$key, $label, $url])
        <div>
            <p style="font-size:.85rem;font-weight:600;margin-bottom:.35rem">{{ $label }}</p>
            <div style="display:flex;gap:.5rem;align-items:center">
                <code style="flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;padding:.5rem .75rem;border-radius:.5rem;background:rgba(127,127,127,.12);font-size:.8rem">{{ $url }}</code>
                <x-filament::button size="sm" color="gray" x-on:click="copy(@js($url), '{{ $key }}')">
                    <span x-text="copied === '{{ $key }}' ? 'Copied!' : 'Copy'">Copy</span>
                </x-filament::button>
            </div>
        </div>
    @endforeach

    <p style="font-size:.8rem;opacity:.75">
        Tip: Click-to-WhatsApp ads on Facebook and Instagram open a 72-hour free window when the customer messages you from the ad.
    </p>
</div>
