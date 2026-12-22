<x-mail::layout>
{{-- Header --}}
<x-slot:header>
<x-mail::header :url="config('app.url')">
{{ config('app.name') }}
</x-mail::header>
</x-slot:header>

{{-- Body --}}
{!! $slot !!}

{{-- Subcopy --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Footer --}}
<x-slot:footer>
<x-mail::footer>
**WatNexus** · WhatsApp Business messaging for teams

[Website]({{ config('app.url') }}) · [Help]({{ rtrim(config('app.url'), '/') }}/docs) · [Privacy]({{ rtrim(config('app.url'), '/') }}/privacy)

© {{ date('Y') }} WatNexus. You're receiving this email because of your WatNexus account.
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
