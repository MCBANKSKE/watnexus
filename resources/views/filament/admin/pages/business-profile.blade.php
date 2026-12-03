<x-filament-panels::page>
    @php
        $number = $this->number;
        $verticals = \App\Services\WhatsApp\Profile\BusinessProfileService::VERTICALS;
        $p = $profile;
    @endphp

    @if ($this->numbers->isEmpty())
        <x-filament::section>
            <x-slot name="heading">No connected WhatsApp number</x-slot>
            <p>Connect a WhatsApp number first; the business profile belongs to a phone number.</p>
            <x-filament::button tag="a" :href="route('whatsapp.connect')" style="margin-top: 1rem;">Connect WhatsApp</x-filament::button>
        </x-filament::section>
    @else
        <div class="bp-layout">
            <div class="bp-main">
                @if ($this->numbers->count() > 1)
                    <x-filament::section>
                        <label class="bp-number">
                            <span>Phone number</span>
                            <select wire:model.live="phoneNumberId">
                                @foreach ($this->numbers as $n)
                                    <option value="{{ $n->id }}">{{ $n->label }}{{ $n->is_default ? ' — default' : '' }}</option>
                                @endforeach
                            </select>
                        </label>
                    </x-filament::section>
                @endif

                @if ($loadError)
                    <div class="bp-alert">
                        Couldn't load the current profile from WhatsApp: {{ $loadError }}
                        @if (! empty($p)) Showing the last saved copy. @endif
                        @if ($permissionProblem)
                            <p class="bp-hint"><strong>How to fix:</strong> the WhatsApp connection can send messages but isn't allowed to manage the business profile.
                                <a href="{{ route('whatsapp.connect') }}">Reconnect WhatsApp</a> and approve every permission, including <em>Manage WhatsApp Business accounts</em>.
                                If you connected with a system-user token, give that system user <em>Full control</em> of the WhatsApp account and generate a new token with <code>whatsapp_business_management</code>.</p>
                        @endif
                    </div>
                @endif

                <form wire:submit="save" class="bp-form">
                    {{ $this->form }}
                    <div class="bp-actions">
                        <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="save,data.photo">Save to WhatsApp</x-filament::button>
                        <x-filament::button color="gray" wire:click="loadProfile" wire:target="loadProfile">Reload from WhatsApp</x-filament::button>
                    </div>
                </form>
            </div>

            <aside class="bp-preview" aria-label="Preview">
                <p class="bp-preview__label">How customers see you</p>
                <div class="bp-phone">
                    <div class="bp-phone__top">
                        @if (! empty($p['profile_picture_url']))
                            <img class="bp-avatar" src="{{ $p['profile_picture_url'] }}" alt="Profile photo" referrerpolicy="no-referrer">
                        @else
                            <div class="bp-avatar bp-avatar--empty">{{ mb_strtoupper(mb_substr($number?->display_name ?: 'W', 0, 1)) }}</div>
                        @endif
                        <strong>{{ $number?->display_name ?: 'Your business' }} <span class="bp-badge" title="Business account">✓</span></strong>
                        <span class="bp-muted">{{ $number?->phone_number }}</span>
                        <span class="bp-muted">Business account</span>
                    </div>

                    <div class="bp-card">
                        @if (filled($data['about'] ?? null))<p class="bp-about">{{ $data['about'] }}</p>@endif
                        @if (filled($data['description'] ?? null))<p>{!! nl2br(e($data['description'])) !!}</p>@endif
                        @if (filled($data['vertical'] ?? null))<p class="bp-row">🏷️ {{ $verticals[$data['vertical']] ?? $data['vertical'] }}</p>@endif
                        @if (filled($data['address'] ?? null))<p class="bp-row">📍 {{ $data['address'] }}</p>@endif
                        @if (filled($data['email'] ?? null))<p class="bp-row">✉️ {{ $data['email'] }}</p>@endif
                        @foreach (array_filter([$data['website_1'] ?? null, $data['website_2'] ?? null]) as $site)
                            <p class="bp-row bp-link">🔗 {{ $site }}</p>
                        @endforeach
                        @if (! array_filter(array_intersect_key($data ?? [], array_flip(['about', 'description', 'vertical', 'address', 'email', 'website_1', 'website_2']))))
                            <p class="bp-muted">Add details on the left — they appear here as you type.</p>
                        @endif
                    </div>
                </div>
                <p class="bp-note">The display name (<strong>{{ $number?->display_name ?: '—' }}</strong>) is reviewed by Meta and can only be changed in WhatsApp Manager.</p>
            </aside>
        </div>
    @endif

    <style>
        .bp-layout { display: grid; grid-template-columns: minmax(0, 1fr) 340px; gap: 1.5rem; align-items: start; }
        .bp-main { display: grid; gap: 1rem; min-width: 0; }
        .bp-form { display: grid; gap: 1rem; }
        .bp-actions { display: flex; gap: .5rem; flex-wrap: wrap; }
        .bp-number { display: grid; gap: .4rem; font-weight: 600; font-size: .9rem; }
        .bp-number select { border-radius: .5rem; border: 1px solid rgba(127, 127, 127, .3); padding: .5rem .75rem; background: transparent; }
        .bp-alert { padding: .75rem 1rem; border-radius: .75rem; background: rgba(245, 158, 11, .12); color: #92400e; font-size: .88rem; }
        .dark .bp-alert { color: #fcd34d; }
        .bp-hint { margin: .5rem 0 0; } .bp-hint a { text-decoration: underline; font-weight: 600; }
        .bp-preview { position: sticky; top: 5.5rem; display: grid; gap: .6rem; }
        .bp-preview__label { margin: 0; font-size: .75rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; opacity: .6; }
        .bp-phone { border-radius: 1.75rem; border: 8px solid #111b21; background: #f0f2f5; overflow: hidden; box-shadow: 0 20px 40px rgba(0, 0, 0, .15); }
        .dark .bp-phone { background: #0b141a; border-color: #2a3942; }
        .bp-phone__top { display: grid; justify-items: center; gap: .2rem; padding: 1.5rem 1rem 1rem; background: #fff; text-align: center; }
        .dark .bp-phone__top { background: #111b21; }
        .bp-avatar { width: 96px; height: 96px; border-radius: 50%; object-fit: cover; margin-bottom: .5rem; }
        .bp-avatar--empty { display: grid; place-items: center; background: #d9fdd3; color: #075e54; font-size: 2.2rem; font-weight: 700; }
        .bp-phone__top strong { font-size: 1.1rem; }
        .bp-badge { display: inline-grid; place-items: center; width: 18px; height: 18px; border-radius: 50%; background: #25d366; color: #fff; font-size: .7rem; vertical-align: middle; }
        .bp-muted { color: #667781; font-size: .82rem; }
        .bp-card { margin: .6rem; padding: .9rem 1rem; border-radius: .9rem; background: #fff; display: grid; gap: .55rem; font-size: .86rem; line-height: 1.45; }
        .dark .bp-card { background: #111b21; }
        .bp-card p { margin: 0; overflow-wrap: anywhere; }
        .bp-about { font-style: italic; }
        .bp-link { color: #027eb5; }
        .bp-note { margin: 0; font-size: .78rem; opacity: .7; }
        @media (max-width: 1100px) { .bp-layout { grid-template-columns: 1fr; } .bp-preview { position: static; max-width: 380px; } }
    </style>
</x-filament-panels::page>
