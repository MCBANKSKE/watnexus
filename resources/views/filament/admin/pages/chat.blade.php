<x-filament-panels::page>
@php
    $conversation = $this->selectedConversation;
    $closesAt = $this->windowClosesAt;
    $filters = ['open' => 'Open', 'unread' => 'Unread', 'pending' => 'Pending', 'closed' => 'Closed', 'all' => 'All'];
    $statusLabel = ['open' => 'Open', 'pending' => 'Pending', 'closed' => 'Closed'];
    $firstNameToken = '{'.'{contact.first_name}'.'}';
    $mediaService = app(\App\Services\Messaging\MessageMediaService::class);
    $mediaLabels = ['image' => '📷 Photo', 'video' => '🎬 Video', 'audio' => '🎵 Audio', 'document' => '📄 Document', 'sticker' => '🙂 Sticker', 'location' => '📍 Location', 'interactive' => '🔘 Button reply'];
@endphp

<div class="wn-chat {{ $conversation ? 'has-selection' : '' }} {{ $showNewChat ? 'is-new' : '' }}" wire:poll.10s.visible>

    {{-- ============ Conversation list ============ --}}
    <aside class="wn-list" aria-label="Conversations">
        <div class="wn-list__head">
            <div class="wn-list__title">
                <div>
                    <h2>Inbox</h2>
                    <span>{{ number_format($this->counts['all']) }} conversations</span>
                </div>
                <button type="button" class="wn-new" wire:click="openNewChat">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
                    New chat
                </button>
            </div>
            <label class="wn-search">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                <input type="search" wire:model.live.debounce.400ms="search" placeholder="Search name, number or message" aria-label="Search conversations">
            </label>
            <div class="wn-filters" role="tablist">
                @foreach ($filters as $key => $label)
                    <button type="button" role="tab" wire:click="setFilter('{{ $key }}')" aria-selected="{{ $filter === $key ? 'true' : 'false' }}" class="wn-chip {{ $filter === $key ? 'is-active' : '' }}">
                        {{ $label }}
                        @if (($this->counts[$key] ?? 0) > 0 && $key !== 'all')
                            <b>{{ $this->counts[$key] }}</b>
                        @endif
                    </button>
                @endforeach
            </div>
        </div>

        <div class="wn-list__items">
            @forelse ($this->conversations as $item)
                @php $c = $item->contact; @endphp
                <button type="button" wire:key="conv-{{ $item->id }}" wire:click="selectConversation({{ $item->id }})"
                        class="wn-item {{ $selectedConversationId === $item->id ? 'is-active' : '' }} {{ $item->unread_count ? 'is-unread' : '' }}">
                    <span class="wn-avatar" style="--hue: {{ \App\Filament\Pages\Chat::avatarHue($c) }}">{{ \App\Filament\Pages\Chat::initials($c) }}</span>
                    <span class="wn-item__body">
                        <span class="wn-item__row">
                            <span class="wn-item__name">{{ \App\Filament\Pages\Chat::displayName($c) }} <small class="wn-flag">{{ \App\Filament\Pages\Chat::flag($c) }}</small></span>
                            <span class="wn-item__time">{{ $item->last_message_at?->isToday() ? $item->last_message_at->format('H:i') : $item->last_message_at?->format('M j') }}</span>
                        </span>
                        <span class="wn-item__row">
                            <span class="wn-item__preview">
                                @if ($item->last_message_direction === 'outbound')<span class="wn-you">You:</span>@endif
                                {{ \Illuminate\Support\Str::limit($item->last_message ?: 'No messages yet', 70) }}
                            </span>
                            @if ($item->unread_count)
                                <span class="wn-badge">{{ $item->unread_count }}</span>
                            @elseif ($item->status !== 'open')
                                <span class="wn-tag wn-tag--{{ $item->status }}">{{ $statusLabel[$item->status] ?? $item->status }}</span>
                            @endif
                        </span>
                    </span>
                </button>
            @empty
                <div class="wn-empty-list">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.4A8 8 0 1 1 21 12z"/></svg>
                    @if (trim($search) !== '')
                        <p>No conversations match “{{ $search }}”.</p>
                    @elseif ($filter !== 'all')
                        <p>No {{ strtolower($filters[$filter]) }} conversations.</p>
                        <button type="button" class="wn-link" wire:click="setFilter('all')">Show all</button>
                    @else
                        <p>No conversations yet.</p>
                        <small>They appear here when you send a campaign or a customer messages your number.</small>
                    @endif
                </div>
            @endforelse
        </div>
    </aside>

    {{-- ============ Chat panel ============ --}}
    <section class="wn-panel" aria-label="Conversation">
        @if ($showNewChat)
            <header class="wn-panel__head">
                <button type="button" class="wn-icon-btn wn-back" wire:click="cancelNewChat" aria-label="Back to conversations">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M15 18l-6-6 6-6"/></svg>
                </button>
                <div class="wn-panel__who"><strong>New chat</strong><span>Message any WhatsApp number</span></div>
            </header>
            <div class="wn-newchat">
                <form class="wn-newchat__card" wire:submit="startNewChat">
                    <h3>Start a conversation</h3>
                    <p>WhatsApp lets businesses start a conversation only with an <strong>approved template</strong>. After you send it, the customer's reply opens a 24-hour window for normal chat.</p>
                    <div class="wn-field">
                        <span>WhatsApp number</span>
                        <div class="wn-phone">
                            @if (count($this->countryOptions))
                                <select wire:model="newChatCountry" aria-label="Country">
                                    @foreach ($this->countryOptions as $iso => $label)
                                        <option value="{{ $iso }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            @endif
                            <input type="tel" wire:model="newChatPhone" placeholder="712 345 678" autofocus autocomplete="off" aria-label="Phone number">
                        </div>
                        <small>Customers in any country: pick their country, or type the full number starting with + (e.g. +44 7911 123456).</small>
                        @error('newChatPhone')<em>{{ $message }}</em>@enderror
                    </div>
                    <label class="wn-field">
                        <span>Name <small>(optional)</small></span>
                        <input type="text" wire:model="newChatName" placeholder="Customer name" autocomplete="off">
                    </label>
                    <div class="wn-newchat__actions">
                        <button type="button" class="wn-btn-ghost" wire:click="cancelNewChat">Cancel</button>
                        <button type="submit" class="wn-send wn-send--text" wire:loading.attr="disabled" wire:target="startNewChat">Continue →</button>
                    </div>
                </form>
            </div>
        @elseif ($conversation)
            @php $contact = $conversation->contact; @endphp
            <header class="wn-panel__head">
                <button type="button" class="wn-icon-btn wn-back" wire:click="closeConversationPanel" aria-label="Back to conversations">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M15 18l-6-6 6-6"/></svg>
                </button>
                <span class="wn-avatar wn-avatar--lg" style="--hue: {{ \App\Filament\Pages\Chat::avatarHue($contact) }}">{{ \App\Filament\Pages\Chat::initials($contact) }}</span>
                <div class="wn-panel__who">
                    <strong>{{ \App\Filament\Pages\Chat::displayName($contact) }}</strong>
                    <span>
                        @if ($contact && ($contact->name || $contact->whatsapp_name))+{{ $contact->phone }} · @endif
                        @if ($country = \App\Filament\Pages\Chat::countryLabel($contact)){{ $country }} · @endif
                        via {{ $conversation->whatsappPhoneNumber?->phone_number ?? 'unknown number' }}
                    </span>
                </div>
                <div class="wn-panel__actions">
                    <select class="wn-status wn-status--{{ $conversation->status }}" aria-label="Conversation status" wire:change="setStatus($event.target.value)">
                        @foreach ($statusLabel as $key => $label)
                            <option value="{{ $key }}" @selected($conversation->status === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @if ($contact)
                        <a class="wn-icon-btn" href="{{ \App\Filament\Resources\Contacts\ContactResource::getUrl('edit', ['record' => $contact]) }}" title="Contact details" aria-label="Contact details">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="8" r="4"/><path d="M4 21v-1a8 8 0 0 1 16 0v1"/></svg>
                        </a>
                    @endif
                </div>
            </header>

            <div class="wn-messages" wire:key="msgs-{{ $conversation->id }}-{{ $this->messages->count() }}-{{ $this->messages->last()?->status }}"
                 x-data x-init="$nextTick(() => { $el.scrollTop = $el.scrollHeight })">
                @php $lastDay = null; @endphp
                @forelse ($this->messages as $msg)
                    @php
                        $day = $msg->created_at->isToday() ? 'Today' : ($msg->created_at->isYesterday() ? 'Yesterday' : $msg->created_at->format('l, M j, Y'));
                        $out = $msg->direction === 'outbound';
                    @endphp
                    @if ($day !== $lastDay)
                        <div class="wn-day"><span>{{ $day }}</span></div>
                        @php $lastDay = $day; @endphp
                    @endif

                    <div class="wn-row {{ $out ? 'is-out' : 'is-in' }}" wire:key="m-{{ $msg->id }}">
                        <div class="wn-bubble {{ $msg->status === 'failed' ? 'is-failed' : '' }}">
                            @if ($msg->type === 'template')
                                <span class="wn-bubble__label">Template{{ $msg->messageTemplate?->name ? ' · '.$msg->messageTemplate->name : '' }}</span>
                            @elseif (isset($mediaLabels[$msg->type]) && ! $mediaService->hasMedia($msg))
                                <span class="wn-bubble__label">{{ $mediaLabels[$msg->type] }}</span>
                            @endif

                            @if ($mediaService->hasMedia($msg))
                                @php $src = route('messages.media', $msg->id); @endphp
                                <div class="wn-media wn-media--{{ $msg->type }}">
                                    @switch($msg->type)
                                        @case('image')
                                        @case('sticker')
                                            <a href="{{ $src }}" target="_blank" rel="noopener" title="Open full size">
                                                <img src="{{ $src }}" alt="{{ $msg->body ?: 'Photo' }}" loading="lazy" onerror="this.closest('.wn-media').classList.add('is-missing')">
                                            </a>
                                            @break
                                        @case('video')
                                            <video src="{{ $src }}" controls preload="metadata"></video>
                                            @break
                                        @case('audio')
                                            <audio src="{{ $src }}" controls preload="none"></audio>
                                            @break
                                        @default
                                            <a class="wn-doc" href="{{ $src }}?download=1">
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M12 11v6M9.5 14.5 12 17l2.5-2.5"/></svg>
                                                <span>
                                                    <b>{{ $mediaService->filename($msg) }}</b>
                                                    <small>{{ strtoupper(pathinfo($mediaService->filename($msg), PATHINFO_EXTENSION) ?: 'File') }} · Download</small>
                                                </span>
                                            </a>
                                    @endswitch
                                    <span class="wn-media__missing">This file is no longer available from WhatsApp.</span>
                                </div>
                            @endif

                            @if (filled($msg->body))
                                <div class="wn-bubble__text">{!! nl2br(e($msg->body)) !!}</div>
                            @elseif (! isset($mediaLabels[$msg->type]) && ! $mediaService->hasMedia($msg))
                                <div class="wn-bubble__text wn-muted">Unsupported message</div>
                            @endif

                            @if ($msg->status === 'failed')
                                <div class="wn-bubble__error">Not delivered{{ $msg->error_message ? ': '.\Illuminate\Support\Str::limit($msg->error_message, 160) : '' }}</div>
                            @endif

                            <div class="wn-bubble__meta">
                                @if ($out && $msg->sender)<span>{{ $msg->sender->name }} ·</span>@endif
                                <time datetime="{{ $msg->created_at->toIso8601String() }}" title="{{ $msg->created_at->format('M j, Y H:i') }}">{{ $msg->created_at->format('H:i') }}</time>
                                @if ($out)
                                    @switch($msg->status)
                                        @case('read')
                                            <svg class="wn-tick is-read" viewBox="0 0 18 12" aria-label="Read"><path d="M1 6.5l3.5 3.5L11 3M7 10l1 0.5L16 2" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                            @break
                                        @case('delivered')
                                            <svg class="wn-tick" viewBox="0 0 18 12" aria-label="Delivered"><path d="M1 6.5l3.5 3.5L11 3M7 10l1 0.5L16 2" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                            @break
                                        @case('sent')
                                            <svg class="wn-tick" viewBox="0 0 18 12" aria-label="Sent"><path d="M3 6.5l3.5 3.5L14 2" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                            @break
                                        @case('failed')
                                            <svg class="wn-tick is-failed" viewBox="0 0 24 24" aria-label="Failed"><circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="2"/><path d="M12 7v6M12 16.5v.5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                                            @break
                                        @default
                                            <svg class="wn-tick" viewBox="0 0 24 24" aria-label="Sending"><circle cx="12" cy="12" r="8" fill="none" stroke="currentColor" stroke-width="2"/><path d="M12 8v4l3 2" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                                    @endswitch
                                @endif
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="wn-empty-chat">No messages in this conversation yet.</div>
                @endforelse
            </div>

            <footer class="wn-composer">
                @if ($closesAt)
                    <div class="wn-window is-open">
                        <span class="wn-dot"></span>
                        Reply window open — closes {{ $closesAt->diffForHumans() }}
                    </div>
                @elseif (! $this->customerHasWritten)
                    <div class="wn-window is-closed">
                        <span class="wn-dot"></span>
                        <span>{{ \App\Filament\Pages\Chat::displayName($contact) }} hasn't messaged you yet. WhatsApp requires an approved template to start — when they reply you can chat freely for 24 hours.</span>
                    </div>
                @else
                    <div class="wn-window is-closed">
                        <span class="wn-dot"></span>
                        <span>More than 24 hours since their last message. Send a template to restart — when they reply you can chat freely again.</span>
                    </div>
                @endif

                @if ($this->deliveryNotice === 'queued')
                    <div class="wn-notice wn-notice--danger">
                        Messages are waiting to be sent. The background worker that delivers messages isn't running — ask your administrator to start the queue worker (<code>php artisan queue:work</code> or the cron job).
                    </div>
                @elseif ($this->deliveryNotice === 'no_receipts')
                    <div class="wn-notice">
                        WhatsApp accepted your messages (✓) but hasn't reported delivery yet. Check that the number is correct and on WhatsApp. If your Meta app is still in Development mode, Meta doesn't send delivery updates — look at the customer's phone instead.
                    </div>
                @endif

                <div x-data="{ templateOpen: {{ $closesAt ? 'false' : 'true' }} }">
                    @if ($closesAt)
                        @if ($attachment)
                            <div class="wn-attachment">
                                @if (str_starts_with((string) $attachment->getMimeType(), 'image/') && $attachment->isPreviewable())
                                    <img src="{{ $attachment->temporaryUrl() }}" alt="">
                                @else
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/></svg>
                                @endif
                                <span><b>{{ $attachment->getClientOriginalName() }}</b><small>{{ number_format($attachment->getSize() / 1024 / 1024, 2) }} MB · type a caption below (optional)</small></span>
                                <button type="button" class="wn-icon-btn" wire:click="removeAttachment" aria-label="Remove file">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg>
                                </button>
                            </div>
                        @endif
                        @error('attachment')<div class="wn-notice wn-notice--danger">{{ $message }}</div>@enderror
                        <div class="wn-uploading" wire:loading wire:target="attachment">Uploading file…</div>

                        <form class="wn-input" wire:submit="sendMessage">
                            <label class="wn-icon-btn" title="Attach a photo, video, audio or document" aria-label="Attach a file">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="m21.4 11.6-9.2 9.2a6 6 0 0 1-8.5-8.5l9.2-9.2a4 4 0 0 1 5.7 5.7l-9.2 9.2a2 2 0 0 1-2.8-2.8l8.5-8.5"/></svg>
                                <input type="file" wire:model="attachment" hidden
                                       accept="image/jpeg,image/png,video/mp4,video/3gpp,audio/aac,audio/mp4,audio/mpeg,audio/amr,audio/ogg,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv">
                            </label>
                            <textarea wire:model="message" rows="1" maxlength="4096" placeholder="{{ $attachment ? 'Add a caption (optional)' : 'Type a message' }}"
                                      x-on:input="$el.style.height = 'auto'; $el.style.height = Math.min($el.scrollHeight, 160) + 'px'"
                                      x-on:keydown.enter="if (! $event.shiftKey) { $event.preventDefault(); $wire.sendMessage().then(() => { $el.style.height = 'auto' }) }"
                                      aria-label="Message"></textarea>
                            <button type="button" class="wn-icon-btn" x-on:click="templateOpen = ! templateOpen" title="Send a template" aria-label="Send a template">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h4"/></svg>
                            </button>
                            <button type="submit" class="wn-send" aria-label="Send" wire:loading.attr="disabled" wire:target="sendMessage,attachment">
                                <svg viewBox="0 0 24 24" fill="currentColor"><path d="M3.4 20.4 21 12 3.4 3.6 3.4 10l12.6 2-12.6 2z"/></svg>
                            </button>
                        </form>
                        <p class="wn-hint">Enter to send · Shift + Enter for a new line · 📎 photos (JPG/PNG, 5 MB), video, audio and documents (16 MB)</p>
                    @endif

                    <div class="wn-template" x-show="templateOpen" x-cloak>
                        @if ($this->approvedTemplates->isEmpty())
                            <p class="wn-muted">No approved templates yet. <a class="wn-link" href="{{ \App\Filament\Resources\MessageTemplates\MessageTemplateResource::getUrl('create') }}">Create one</a> and submit it to Meta.</p>
                        @else
                            <div class="wn-template__row">
                                <select wire:model.live="selectedTemplateId" aria-label="Template">
                                    <option value="">Choose an approved template…</option>
                                    @foreach ($this->approvedTemplates as $t)
                                        <option value="{{ $t->id }}">{{ $t->name }} ({{ $t->language }})</option>
                                    @endforeach
                                </select>
                                <button type="button" class="wn-send wn-send--text" wire:click="sendTemplate" @disabled(! $this->selectedTemplate) wire:loading.attr="disabled" wire:target="sendTemplate">Send template</button>
                            </div>
                            @if ($this->selectedTemplate)
                                <div class="wn-template__preview">{{ $this->selectedTemplate->bodyText() }}</div>
                                @if (count($templateVariables))
                                    <div class="wn-template__vars">
                                        @foreach ($templateVariables as $i => $value)
                                            <label>
                                                <span>&#123;&#123;{{ $i + 1 }}&#125;&#125;</span>
                                                <input type="text" wire:model="templateVariables.{{ $i }}" placeholder="{{ $i === 0 ? $firstNameToken : 'Value' }}">
                                            </label>
                                        @endforeach
                                    </div>
                                    <p class="wn-hint">Use <code>@{{contact.first_name}}</code> or <code>@{{contact.name}}</code> to personalise.</p>
                                @endif
                            @endif
                        @endif
                    </div>
                </div>
            </footer>
        @else
            <div class="wn-placeholder">
                <div class="wn-placeholder__icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.4A8 8 0 1 1 21 12z"/><path d="M8.5 10h7M8.5 13.5h4.5"/></svg>
                </div>
                <h3>Select a conversation</h3>
                <p>Replies from customers appear here in real time. You can answer freely within 24 hours of their last message, or start a conversation with an approved template.</p>
                <button type="button" class="wn-send wn-send--text" style="margin: 18px auto 0;" wire:click="openNewChat">+ New chat</button>
            </div>
        @endif
    </section>
</div>

<style>
    .wn-chat {
        --wn-bg: #ffffff; --wn-soft: #f4f7f5; --wn-line: #e3e9e6; --wn-text: #10201a; --wn-muted: #64746d;
        --wn-brand: #16a34a; --wn-brand-soft: #e7f8ee; --wn-wall: #efeae2; --wn-in: #ffffff; --wn-out: #d9fdd3;
        --wn-read: #34b7f1; --wn-danger: #dc2626;
        display: grid; grid-template-columns: minmax(280px, 360px) minmax(0, 1fr);
        height: calc(100dvh - 8.5rem); min-height: 520px;
        border: 1px solid var(--wn-line); border-radius: 18px; overflow: hidden; background: var(--wn-bg); color: var(--wn-text);
        box-shadow: 0 1px 2px rgba(16, 32, 26, .04), 0 12px 32px rgba(16, 32, 26, .06);
        font-size: .9rem;
    }
    .dark .wn-chat {
        --wn-bg: #111b21; --wn-soft: #18242b; --wn-line: #233138; --wn-text: #e9edef; --wn-muted: #8696a0;
        --wn-brand: #22c55e; --wn-brand-soft: rgba(34, 197, 94, .14); --wn-wall: #0b141a; --wn-in: #202c33; --wn-out: #005c4b;
    }
    .wn-chat [x-cloak] { display: none !important; }
    .wn-chat button { font: inherit; }

    /* List */
    .wn-list { display: flex; flex-direction: column; min-height: 0; border-right: 1px solid var(--wn-line); background: var(--wn-bg); }
    .wn-list__head { padding: 16px 16px 10px; display: grid; gap: 12px; border-bottom: 1px solid var(--wn-line); }
    .wn-list__title { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
    .wn-list__title > div { display: grid; }
    .wn-new { display: inline-flex; align-items: center; gap: 6px; padding: 7px 12px; border-radius: 10px; border: 0; background: var(--wn-brand); color: #fff; font-weight: 700; font-size: .8rem; cursor: pointer; }
    .wn-new svg { width: 15px; height: 15px; }
    .wn-newchat { flex: 1; overflow-y: auto; display: grid; place-items: center; padding: 24px 16px; }
    .wn-newchat__card { width: 100%; max-width: 440px; background: var(--wn-bg); border: 1px solid var(--wn-line); border-radius: 16px; padding: 24px; display: grid; gap: 14px; box-shadow: 0 8px 24px rgba(0, 0, 0, .06); }
    .wn-newchat__card h3 { margin: 0; font-size: 1.15rem; font-weight: 700; }
    .wn-newchat__card p { margin: 0; color: var(--wn-muted); line-height: 1.5; font-size: .86rem; }
    .wn-newchat__actions { display: flex; justify-content: flex-end; gap: 8px; }
    .wn-field { display: grid; gap: 5px; }
    .wn-field > span { font-weight: 600; font-size: .84rem; }
    .wn-phone { display: flex; gap: 6px; }
    .wn-phone select { flex: 0 0 44%; min-width: 0; padding: 10px 8px; border-radius: 10px; border: 1px solid var(--wn-line); background: var(--wn-soft); color: var(--wn-text); font: inherit; font-size: .85rem; }
    .wn-phone input { flex: 1; min-width: 0; }
    .wn-flag { font-size: .85em; }
    .wn-field input { padding: 10px 12px; border-radius: 10px; border: 1px solid var(--wn-line); background: var(--wn-soft); color: var(--wn-text); font: inherit; }
    .wn-field input:focus { outline: none; border-color: var(--wn-brand); background: var(--wn-bg); box-shadow: 0 0 0 3px var(--wn-brand-soft); }
    .wn-field small { color: var(--wn-muted); font-size: .74rem; }
    .wn-field em { color: var(--wn-danger); font-style: normal; font-size: .8rem; }
    .wn-btn-ghost { padding: 0 14px; height: 42px; border-radius: 10px; border: 1px solid var(--wn-line); background: var(--wn-bg); color: var(--wn-text); font-weight: 600; cursor: pointer; }
    .wn-notice { font-size: .78rem; line-height: 1.45; padding: 8px 10px; border-radius: 10px; background: var(--wn-soft); color: var(--wn-muted); }
    .wn-notice code { font-size: .74rem; }
    .wn-notice--danger { background: rgba(220, 38, 38, .08); color: var(--wn-danger); }
    .wn-list__title h2 { font-size: 1.25rem; font-weight: 700; letter-spacing: -.02em; margin: 0; }
    .wn-list__title span { color: var(--wn-muted); font-size: .78rem; }
    .wn-search { position: relative; display: block; }
    .wn-search svg { position: absolute; left: 11px; top: 50%; transform: translateY(-50%); width: 17px; height: 17px; color: var(--wn-muted); }
    .wn-search input { width: 100%; padding: 9px 12px 9px 36px; border-radius: 10px; border: 1px solid transparent; background: var(--wn-soft); color: var(--wn-text); font-size: .88rem; }
    .wn-search input:focus { outline: none; border-color: var(--wn-brand); background: var(--wn-bg); box-shadow: 0 0 0 3px var(--wn-brand-soft); }
    .wn-filters { display: flex; gap: 6px; overflow-x: auto; scrollbar-width: none; }
    .wn-chip { display: inline-flex; align-items: center; gap: 6px; padding: 5px 11px; border-radius: 999px; border: 0; background: var(--wn-soft); color: var(--wn-muted); font-size: .8rem; font-weight: 600; cursor: pointer; white-space: nowrap; }
    .wn-chip b { background: var(--wn-line); color: var(--wn-text); border-radius: 999px; padding: 0 6px; font-size: .72rem; }
    .wn-chip.is-active { background: var(--wn-brand-soft); color: var(--wn-brand); }
    .wn-chip.is-active b { background: var(--wn-brand); color: #fff; }
    .wn-list__items { flex: 1; overflow-y: auto; padding: 6px; }
    .wn-item { width: 100%; display: flex; gap: 12px; align-items: center; padding: 10px; border: 0; border-radius: 12px; background: none; color: inherit; text-align: left; cursor: pointer; }
    .wn-item:hover { background: var(--wn-soft); }
    .wn-item.is-active { background: var(--wn-brand-soft); }
    .wn-item__body { flex: 1; min-width: 0; display: grid; gap: 2px; }
    .wn-item__row { display: flex; align-items: center; justify-content: space-between; gap: 8px; min-width: 0; }
    .wn-item__name { font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .wn-item__time { flex-shrink: 0; font-size: .72rem; color: var(--wn-muted); }
    .wn-item.is-unread .wn-item__time { color: var(--wn-brand); font-weight: 700; }
    .wn-item__preview { color: var(--wn-muted); font-size: .82rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .wn-item.is-unread .wn-item__preview { color: var(--wn-text); font-weight: 500; }
    .wn-you { color: var(--wn-muted); font-weight: 600; margin-right: 3px; }
    .wn-badge { flex-shrink: 0; min-width: 20px; height: 20px; padding: 0 6px; border-radius: 999px; background: var(--wn-brand); color: #fff; font-size: .72rem; font-weight: 700; display: grid; place-items: center; }
    .wn-tag { flex-shrink: 0; font-size: .68rem; font-weight: 700; padding: 2px 7px; border-radius: 999px; background: var(--wn-soft); color: var(--wn-muted); }
    .wn-tag--pending { background: #fef3c7; color: #92400e; }
    .dark .wn-tag--pending { background: rgba(245, 158, 11, .15); color: #fcd34d; }
    .wn-avatar { --hue: 150; flex-shrink: 0; width: 44px; height: 44px; border-radius: 50%; display: grid; place-items: center; font-weight: 700; font-size: .85rem; color: hsl(var(--hue) 45% 28%); background: hsl(var(--hue) 60% 88%); }
    .dark .wn-avatar { color: hsl(var(--hue) 60% 85%); background: hsl(var(--hue) 30% 26%); }
    .wn-avatar--lg { width: 42px; height: 42px; }
    .wn-empty-list { display: grid; justify-items: center; gap: 6px; text-align: center; padding: 48px 20px; color: var(--wn-muted); }
    .wn-empty-list svg { width: 40px; height: 40px; opacity: .6; }
    .wn-empty-list p { margin: 0; color: var(--wn-text); font-weight: 600; }
    .wn-link { border: 0; background: none; padding: 0; color: var(--wn-brand); font-weight: 600; cursor: pointer; text-decoration: none; }

    /* Panel */
    .wn-panel { display: flex; flex-direction: column; min-width: 0; min-height: 0; background: var(--wn-wall); }
    .wn-panel__head { display: flex; align-items: center; gap: 12px; padding: 10px 16px; background: var(--wn-bg); border-bottom: 1px solid var(--wn-line); }
    .wn-panel__who { flex: 1; min-width: 0; display: grid; }
    .wn-panel__who strong { font-size: .98rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .wn-panel__who span { color: var(--wn-muted); font-size: .78rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .wn-panel__actions { display: flex; align-items: center; gap: 6px; }
    .wn-status { appearance: none; border: 1px solid var(--wn-line); border-radius: 999px; padding: 5px 28px 5px 12px; font-size: .78rem; font-weight: 700; cursor: pointer; background: var(--wn-soft) url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%2364746d' stroke-width='2.4'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E") no-repeat right 9px center / 13px; color: var(--wn-text); }
    .wn-status--open { background-color: var(--wn-brand-soft); color: var(--wn-brand); border-color: transparent; }
    .wn-status--pending { background-color: #fef3c7; color: #92400e; border-color: transparent; }
    .wn-icon-btn { flex-shrink: 0; width: 36px; height: 36px; display: grid; place-items: center; border-radius: 10px; border: 0; background: none; color: var(--wn-muted); cursor: pointer; }
    .wn-icon-btn:hover { background: var(--wn-soft); color: var(--wn-text); }
    .wn-icon-btn svg { width: 20px; height: 20px; }
    .wn-back { display: none; }

    .wn-messages { flex: 1; overflow-y: auto; padding: 18px clamp(12px, 4vw, 56px); display: flex; flex-direction: column; gap: 3px;
        background-image: radial-gradient(rgba(0, 0, 0, .035) 1px, transparent 1px); background-size: 18px 18px; }
    .dark .wn-messages { background-image: radial-gradient(rgba(255, 255, 255, .03) 1px, transparent 1px); }
    .wn-day { display: flex; justify-content: center; margin: 12px 0 8px; }
    .wn-day span { background: var(--wn-bg); color: var(--wn-muted); font-size: .72rem; font-weight: 600; padding: 4px 12px; border-radius: 8px; box-shadow: 0 1px 1px rgba(0, 0, 0, .06); }
    .wn-row { display: flex; }
    .wn-row.is-out { justify-content: flex-end; }
    .wn-row + .wn-row.is-in, .wn-row + .wn-row.is-out { margin-top: 2px; }
    .wn-row.is-in + .wn-row.is-out, .wn-row.is-out + .wn-row.is-in { margin-top: 8px; }
    .wn-bubble { position: relative; max-width: min(72%, 560px); padding: 7px 10px 5px; border-radius: 10px; background: var(--wn-in); box-shadow: 0 1px 1px rgba(0, 0, 0, .08); line-height: 1.45; }
    .wn-row.is-in .wn-bubble { border-top-left-radius: 3px; }
    .wn-row.is-out .wn-bubble { background: var(--wn-out); border-top-right-radius: 3px; }
    .wn-bubble.is-failed { box-shadow: 0 0 0 1px rgba(220, 38, 38, .45); }
    .wn-bubble__label { display: block; font-size: .7rem; font-weight: 700; color: var(--wn-brand); margin-bottom: 2px; text-transform: none; }
    .wn-bubble__text { white-space: normal; overflow-wrap: anywhere; }
    .wn-media { margin: 2px -4px 4px; }
    .wn-media img { display: block; max-width: min(320px, 100%); max-height: 360px; border-radius: 8px; object-fit: cover; background: var(--wn-soft); }
    .wn-media--sticker img { max-width: 160px; background: none; }
    .wn-media video { display: block; max-width: min(340px, 100%); max-height: 360px; border-radius: 8px; background: #000; }
    .wn-media audio { display: block; width: min(300px, 70vw); }
    .wn-doc { display: flex; align-items: center; gap: 10px; padding: 8px 10px; border-radius: 8px; background: rgba(0, 0, 0, .05); color: inherit; text-decoration: none; min-width: 220px; }
    .dark .wn-doc { background: rgba(255, 255, 255, .06); }
    .wn-doc svg { width: 30px; height: 30px; flex-shrink: 0; color: var(--wn-brand); }
    .wn-doc span { display: grid; min-width: 0; }
    .wn-doc b { font-size: .85rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .wn-doc small { color: var(--wn-muted); font-size: .72rem; }
    .wn-media__missing { display: none; font-size: .78rem; color: var(--wn-muted); font-style: italic; }
    .wn-media.is-missing a, .wn-media.is-missing img { display: none; }
    .wn-media.is-missing .wn-media__missing { display: block; }
    .wn-attachment { display: flex; align-items: center; gap: 10px; padding: 8px 10px; border-radius: 12px; background: var(--wn-soft); border: 1px solid var(--wn-line); }
    .wn-attachment img { width: 48px; height: 48px; object-fit: cover; border-radius: 8px; }
    .wn-attachment > svg { width: 28px; height: 28px; color: var(--wn-brand); }
    .wn-attachment span { flex: 1; display: grid; min-width: 0; }
    .wn-attachment b { font-size: .85rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .wn-attachment small { color: var(--wn-muted); font-size: .74rem; }
    .wn-uploading { font-size: .78rem; color: var(--wn-muted); }
    label.wn-icon-btn { cursor: pointer; }
    .wn-bubble__media { display: inline-block; margin: 2px 0 4px; color: var(--wn-brand); font-weight: 600; font-size: .82rem; }
    .wn-bubble__error { margin-top: 4px; font-size: .76rem; color: var(--wn-danger); }
    .wn-bubble__meta { display: flex; align-items: center; justify-content: flex-end; gap: 4px; margin-top: 2px; font-size: .68rem; color: var(--wn-muted); }
    .wn-tick { width: 16px; height: 11px; color: var(--wn-muted); }
    .wn-tick.is-read { color: var(--wn-read); }
    .wn-tick.is-failed { width: 13px; height: 13px; color: var(--wn-danger); }
    .wn-muted { color: var(--wn-muted); }
    .wn-empty-chat { margin: auto; color: var(--wn-muted); background: var(--wn-bg); padding: 8px 14px; border-radius: 10px; }

    /* Composer */
    .wn-composer { background: var(--wn-bg); border-top: 1px solid var(--wn-line); padding: 10px 16px 12px; display: grid; gap: 8px; }
    .wn-window { display: flex; align-items: center; gap: 8px; font-size: .78rem; font-weight: 600; }
    .wn-window.is-open { color: var(--wn-brand); }
    .wn-window.is-closed { color: #b45309; }
    .dark .wn-window.is-closed { color: #fbbf24; }
    .wn-dot { width: 8px; height: 8px; border-radius: 50%; background: currentColor; box-shadow: 0 0 0 3px color-mix(in srgb, currentColor 20%, transparent); }
    .wn-input { display: flex; align-items: flex-end; gap: 6px; }
    .wn-input textarea { flex: 1; resize: none; min-height: 42px; max-height: 160px; padding: 10px 14px; border-radius: 12px; border: 1px solid var(--wn-line); background: var(--wn-soft); color: var(--wn-text); font: inherit; line-height: 1.4; }
    .wn-input textarea:focus { outline: none; border-color: var(--wn-brand); background: var(--wn-bg); box-shadow: 0 0 0 3px var(--wn-brand-soft); }
    .wn-send { flex-shrink: 0; width: 42px; height: 42px; display: grid; place-items: center; border: 0; border-radius: 50%; background: var(--wn-brand); color: #fff; cursor: pointer; }
    .wn-send:hover { filter: brightness(1.05); }
    .wn-send:disabled { opacity: .5; cursor: not-allowed; }
    .wn-send svg { width: 20px; height: 20px; }
    .wn-send--text { width: auto; padding: 0 16px; border-radius: 10px; font-weight: 700; font-size: .85rem; }
    .wn-hint { margin: 0; color: var(--wn-muted); font-size: .72rem; }
    .wn-hint code { font-size: .72rem; background: var(--wn-soft); padding: 1px 4px; border-radius: 4px; }
    .wn-template { display: grid; gap: 8px; padding: 10px; border-radius: 12px; background: var(--wn-soft); border: 1px solid var(--wn-line); }
    .wn-template__row { display: flex; gap: 8px; }
    .wn-template select, .wn-template input { flex: 1; min-width: 0; padding: 9px 12px; border-radius: 10px; border: 1px solid var(--wn-line); background: var(--wn-bg); color: var(--wn-text); font: inherit; font-size: .86rem; }
    .wn-template select:focus, .wn-template input:focus { outline: none; border-color: var(--wn-brand); }
    .wn-template__preview { background: var(--wn-out); border-radius: 10px; padding: 8px 10px; white-space: pre-line; font-size: .85rem; }
    .wn-template__vars { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 8px; }
    .wn-template__vars label { display: flex; align-items: center; gap: 6px; }
    .wn-template__vars span { font-family: ui-monospace, monospace; font-size: .78rem; color: var(--wn-muted); }

    .wn-placeholder { margin: auto; max-width: 380px; text-align: center; padding: 24px; color: var(--wn-muted); }
    .wn-placeholder__icon { width: 84px; height: 84px; margin: 0 auto 18px; border-radius: 50%; display: grid; place-items: center; background: var(--wn-bg); color: var(--wn-brand); box-shadow: 0 8px 24px rgba(0, 0, 0, .06); }
    .wn-placeholder__icon svg { width: 40px; height: 40px; }
    .wn-placeholder h3 { margin: 0 0 6px; color: var(--wn-text); font-size: 1.1rem; font-weight: 700; }
    .wn-placeholder p { margin: 0; line-height: 1.55; }

    /* Phone / tablet: one pane at a time */
    @media (max-width: 900px) {
        .wn-chat { grid-template-columns: 1fr; height: calc(100dvh - 7.5rem); border-radius: 14px; }
        .wn-chat.has-selection .wn-list, .wn-chat.is-new .wn-list { display: none; }
        .wn-chat:not(.has-selection):not(.is-new) .wn-panel { display: none; }
        .wn-back { display: grid; }
        .wn-bubble { max-width: 85%; }
        .wn-template__row { flex-direction: column; }
        .wn-panel__head { padding: 8px 10px; gap: 8px; }
        .wn-status { padding: 4px 22px 4px 9px; background-position: right 6px center; }
        .wn-panel__actions .wn-icon-btn { display: none; }
    }
</style>
</x-filament-panels::page>
