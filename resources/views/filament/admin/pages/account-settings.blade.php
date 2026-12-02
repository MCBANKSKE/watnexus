<x-filament-panels::page>
    <x-filament::section>
        <x-slot name="heading">Profile</x-slot>
        <dl style="display: grid; grid-template-columns: max-content 1fr; gap: .5rem 1.5rem;">
            <dt style="opacity: .65;">Name</dt><dd>{{ $user->name }}</dd>
            <dt style="opacity: .65;">Email</dt><dd>{{ $user->email }}</dd>
            <dt style="opacity: .65;">Company</dt><dd>{{ $company?->name ?? '—' }}</dd>
            <dt style="opacity: .65;">Member since</dt><dd>{{ $user->created_at?->format('F j, Y') }}</dd>
        </dl>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">Delete account</x-slot>
        <x-slot name="description">Permanently remove your account and data from WatNexus.</x-slot>

        <div style="display: grid; gap: .75rem;">
            @if ($company && $otherMembers === 0)
                <p>You are the only member of <strong>{{ $company->name }}</strong>, so deleting your account also deletes the company and everything in it:</p>
                <ul style="list-style: disc; padding-left: 1.25rem;">
                    @foreach ($counts as $label => $count)
                        <li>{{ number_format($count) }} {{ strtolower($label) }}</li>
                    @endforeach
                    <li>Message templates, contact lists, API keys, webhook settings and logs</li>
                </ul>
            @elseif ($company)
                <p>Other people still use <strong>{{ $company->name }}</strong>. Deleting your account removes only your login; the company and its data stay for your colleagues.</p>
            @endif
            <p style="opacity: .7;">Your WhatsApp Business Account and phone numbers remain in your Meta account; we stop receiving their messages. Export anything you need first.</p>
            <div>{{ $this->deleteAccountAction }}</div>
        </div>
    </x-filament::section>

    <x-filament-actions::modals />
</x-filament-panels::page>
