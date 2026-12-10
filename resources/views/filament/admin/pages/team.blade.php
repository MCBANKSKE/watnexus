<x-filament-panels::page>
    @php($seats = $this->seats)

    <x-filament::section>
        <div style="display:flex;flex-wrap:wrap;gap:1.5rem;align-items:center;justify-content:space-between">
            <div>
                <p style="font-weight:600">
                    {{ $seats['members'] }} {{ \Illuminate\Support\Str::plural('member', $seats['members']) }}
                    @if ($seats['pending']) · {{ $seats['pending'] }} pending {{ \Illuminate\Support\Str::plural('invitation', $seats['pending']) }} @endif
                    @if ($seats['limit'] !== null) · your plan includes {{ $seats['limit'] }} @endif
                </p>
                <p style="font-size:.875rem;opacity:.75">
                    <strong>Admins</strong> manage everything. <strong>Agents</strong> chat with customers in the Inbox and see Conversations and Contacts.
                    Every message shows who sent it.
                </p>
            </div>
            @if ($seats['left'] === 0)
                <x-filament::button tag="a" :href="\App\Filament\Pages\Billing::getUrl()" color="warning" icon="heroicon-o-arrow-up-circle">Upgrade for more seats</x-filament::button>
            @endif
        </div>
    </x-filament::section>

    {{ $this->table }}

    @if ($this->invitations->isNotEmpty())
        <x-filament::section heading="Invitations">
            <div style="display:flex;flex-direction:column;gap:.75rem">
                @foreach ($this->invitations as $invitation)
                    <div wire:key="inv-{{ $invitation->id }}" style="display:flex;flex-wrap:wrap;gap:.75rem;align-items:center;justify-content:space-between">
                        <div>
                            <p style="font-weight:500">{{ $invitation->name ? $invitation->name.' · ' : '' }}{{ $invitation->email }}</p>
                            <p style="font-size:.8rem;opacity:.7">
                                {{ \App\Services\Team\TeamService::ROLES[$invitation->role] ?? 'Agent' }}
                                · invited {{ $invitation->updated_at->diffForHumans() }}{{ $invitation->inviter ? ' by '.$invitation->inviter->name : '' }}
                                · @if ($invitation->isPending()) expires {{ $invitation->expires_at->format('j M') }} @else <span style="color:#dc2626">expired</span> @endif
                            </p>
                        </div>
                        <div style="display:flex;gap:.5rem">
                            <x-filament::button size="sm" color="gray" icon="heroicon-o-arrow-path" wire:click="resendInvitation({{ $invitation->id }})">Resend</x-filament::button>
                            <x-filament::button size="sm" color="danger" outlined icon="heroicon-o-x-mark" wire:click="revokeInvitation({{ $invitation->id }})" wire:confirm="Cancel the invitation to {{ $invitation->email }}?">Cancel</x-filament::button>
                        </div>
                    </div>
                @endforeach
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
