<?php

namespace App\Filament\Pages;

use App\Exceptions\SubscriptionRequiredException;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\WhatsAppPhoneNumber;
use App\Services\Messaging\OutboundMessageService;
use App\Services\Messaging\TemplateComponentBuilder;
use App\Services\WhatsApp\Messaging\MarkMessageAsReadService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\WithFileUploads;
use Throwable;
use UnitEnum;

/**
 * Shared WhatsApp inbox: conversations on the left, the selected chat on
 * the right. Free-text replies are only possible inside WhatsApp's
 * 24-hour customer service window; otherwise an approved template must
 * be sent.
 */
class Chat extends Page
{
    use WithFileUploads;

    protected string $view = 'filament.admin.pages.chat';

    protected static ?string $navigationLabel = 'Chat';

    protected static ?string $title = 'Chat';

    protected static string|UnitEnum|null $navigationGroup = 'Messaging';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?int $navigationSort = 5;

    #[Locked]
    public ?int $selectedConversationId = null;

    public string $message = '';

    /** File chosen in the composer (image, video, audio or document). */
    public $attachment = null;

    /** Caption typed on the attachment preview. */
    public string $attachmentCaption = '';

    public string $search = '';

    public string $filter = 'open';

    public bool $showNewChat = false;

    public string $newChatPhone = '';

    public string $newChatName = '';

    public string $newChatCountry = '';

    public ?int $selectedTemplateId = null;

    /** @var array<int, string> */
    public array $templateVariables = [];

    public static function getNavigationBadge(): ?string
    {
        $unread = (int) Conversation::query()->sum('unread_count');

        return $unread ? (string) $unread : null;
    }

    public function getHeading(): string|\Illuminate\Contracts\Support\Htmlable|null
    {
        return null;
    }

    public function getMaxContentWidth(): \Filament\Support\Enums\Width|string|null
    {
        return \Filament\Support\Enums\Width::Full;
    }

    public function mount(): void
    {
        $requested = request()->integer('conversation');

        if ($requested && Conversation::query()->whereKey($requested)->exists()) {
            $this->openConversation($requested);
        }
    }

    // ------------------------------------------------------------------
    // Data
    // ------------------------------------------------------------------

    protected function conversationsQuery(): Builder
    {
        return Conversation::query()
            ->with(['contact' => fn ($q) => $q->withTrashed(), 'whatsappPhoneNumber'])
            ->when($this->filter === 'unread', fn ($q) => $q->where('unread_count', '>', 0))
            ->when(in_array($this->filter, ['open', 'pending', 'closed'], true), fn ($q) => $q->where('status', $this->filter))
            ->when(trim($this->search) !== '', function ($q) {
                $term = '%'.trim($this->search).'%';
                $digits = preg_replace('/\D+/', '', $this->search);

                $q->where(function ($q) use ($term, $digits) {
                    $q->where('last_message', 'like', $term)
                        ->orWhereHas('contact', function ($c) use ($term, $digits) {
                            $c->where('name', 'like', $term)->orWhere('whatsapp_name', 'like', $term);

                            if ($digits !== '') {
                                $c->orWhere('phone', 'like', '%'.$digits.'%');
                            }
                        });
                });
            })
            ->orderByRaw('last_message_at IS NULL')
            ->orderByDesc('last_message_at')
            ->orderByDesc('id');
    }

    #[Computed]
    public function conversations(): Collection
    {
        return $this->conversationsQuery()->limit(150)->get();
    }

    #[Computed]
    public function counts(): array
    {
        return [
            'open' => Conversation::query()->where('status', 'open')->count(),
            'unread' => Conversation::query()->where('unread_count', '>', 0)->count(),
            'pending' => Conversation::query()->where('status', 'pending')->count(),
            'closed' => Conversation::query()->where('status', 'closed')->count(),
            'all' => Conversation::query()->count(),
        ];
    }

    #[Computed]
    public function selectedConversation(): ?Conversation
    {
        return $this->selectedConversationId
            ? Conversation::query()
                ->with(['contact' => fn ($q) => $q->withTrashed(), 'whatsappPhoneNumber'])
                ->find($this->selectedConversationId)
            : null;
    }

    #[Computed]
    public function messages(): Collection
    {
        $conversation = $this->selectedConversation;

        if (! $conversation) {
            return collect();
        }

        // Latest 200 messages, oldest first (by send time: imported history arrives later).
        return Message::query()
            ->where('conversation_id', $conversation->id)
            ->with(['messageTemplate:id,name', 'sender:id,name'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(200)
            ->get()
            ->reverse()
            ->values();
    }

    /**
     * When the customer's 24-hour service window closes (null if closed).
     */
    #[Computed]
    public function windowClosesAt(): ?\Illuminate\Support\Carbon
    {
        $conversation = $this->selectedConversation;

        if (! $conversation) {
            return null;
        }

        $lastInbound = Message::query()
            ->where('conversation_id', $conversation->id)
            ->where('direction', 'inbound')
            ->max('created_at');

        if (! $lastInbound) {
            return null;
        }

        $closes = \Illuminate\Support\Carbon::parse($lastInbound)->addDay();

        return $closes->isFuture() ? $closes : null;
    }

    /**
     * Facts about the selected customer for the details panel.
     */
    #[Computed]
    public function contactDetails(): ?array
    {
        $conversation = $this->selectedConversation;
        $contact = $conversation?->contact;

        if (! $contact) {
            return null;
        }

        $messages = Message::query()->where('conversation_id', $conversation->id);

        return [
            'country' => static::countryLabel($contact),
            'lists' => $contact->contactLists()->pluck('name')->all(),
            'first_contact' => (clone $messages)->min('created_at'),
            'total' => (clone $messages)->count(),
            'received' => (clone $messages)->where('direction', 'inbound')->count(),
            'sent' => (clone $messages)->where('direction', 'outbound')->count(),
            'failed' => (clone $messages)->where('status', 'failed')->count(),
            'last_inbound' => (clone $messages)->where('direction', 'inbound')->max('created_at'),
            'campaigns' => $contact->campaigns()->count(),
            'files' => (clone $messages)->whereIn('type', ['image', 'video', 'audio', 'document', 'sticker'])->latest('id')->limit(9)->get(),
        ];
    }

    #[Computed]
    public function countryOptions(): array
    {
        return \App\Support\Countries::options();
    }

    /**
     * "🇬🇧 United Kingdom" for a contact's number.
     */
    public static function countryLabel(?Contact $contact): ?string
    {
        $country = $contact ? \App\Support\Countries::detect($contact->phone) : null;

        return $country ? trim($country['emoji'].' '.$country['name']) : null;
    }

    public static function flag(?Contact $contact): string
    {
        return $contact ? (\App\Support\Countries::detect($contact->phone)['emoji'] ?? '') : '';
    }

    #[Computed]
    public function dialCode(): string
    {
        return auth()->user()?->activeCompany()?->dialCode() ?? '254';
    }

    /**
     * Has this customer ever written to us? (If not, WhatsApp requires a
     * template to open the conversation.)
     */
    /**
     * QR-linked numbers (WhatsApp Business app + WatNexus): the phone app can
     * still message customers outside the 24-hour window.
     */
    #[Computed]
    public function onBusinessApp(): bool
    {
        $number = $this->selectedConversation?->whatsappPhoneNumber;

        return $number !== null && \App\Services\WhatsApp\Coexistence\CoexistenceSyncService::isCoexistence($number);
    }

    #[Computed]
    public function customerHasWritten(): bool
    {
        return $this->selectedConversationId !== null && Message::query()
            ->where('conversation_id', $this->selectedConversationId)
            ->where('direction', 'inbound')
            ->exists();
    }

    /**
     * Explain why outbound messages in this chat look stuck:
     * 'queued'      — waiting for the background worker to send them;
     * 'no_receipts' — Meta accepted them but no delivery updates arrived.
     */
    #[Computed]
    public function deliveryNotice(): ?string
    {
        if (! $this->selectedConversationId) {
            return null;
        }

        $outbound = Message::query()
            ->where('conversation_id', $this->selectedConversationId)
            ->where('direction', 'outbound');

        if ((clone $outbound)->whereIn('status', ['queued', 'sending'])->where('created_at', '<=', now()->subMinutes(2))->exists()) {
            return 'queued';
        }

        $latest = (clone $outbound)->latest('id')->first();

        if ($latest && $latest->status === 'sent' && $latest->sent_at?->lte(now()->subMinutes(10))) {
            return 'no_receipts';
        }

        return null;
    }

    #[Computed]
    public function approvedTemplates(): Collection
    {
        return MessageTemplate::query()
            ->where('status', 'approved')
            ->where('category', '!=', 'authentication')
            ->orderBy('name')
            ->get();
    }

    #[Computed]
    public function selectedTemplate(): ?MessageTemplate
    {
        return $this->selectedTemplateId
            ? $this->approvedTemplates->firstWhere('id', $this->selectedTemplateId)
            : null;
    }

    // ------------------------------------------------------------------
    // Actions
    // ------------------------------------------------------------------

    public function selectConversation(int $id): void
    {
        $this->openConversation($id);
    }

    public function openNewChat(): void
    {
        $this->showNewChat = true;
        $this->selectedConversationId = null;
        $this->newChatPhone = '';
        $this->newChatName = '';
        $this->newChatCountry = auth()->user()?->activeCompany()?->countryIso2() ?? 'KE';
        $this->resetErrorBag();
    }

    public function cancelNewChat(): void
    {
        $this->showNewChat = false;
        $this->resetErrorBag();
    }

    /**
     * Start (or reopen) a conversation with any WhatsApp number. The first
     * message must be an approved template, so the template composer opens.
     */
    public function startNewChat(OutboundMessageService $outbound): void
    {
        $company = auth()->user()->activeCompany();

        $this->validate([
            'newChatPhone' => ['required', 'string', 'max:25'],
            'newChatName' => ['nullable', 'string', 'max:255'],
        ], [], ['newChatPhone' => 'WhatsApp number', 'newChatName' => 'name']);

        $code = \App\Support\Countries::codeFor($this->newChatCountry) ?? $company->dialCode();
        $international = \App\Support\Phone::withCountry($this->newChatPhone, $code);

        try {
            $sender = $outbound->resolveSender($company);
            $contact = $outbound->contactFor($company, '+'.$international, trim($this->newChatName) ?: null);
        } catch (\RuntimeException $e) {
            $this->addError('newChatPhone', $e->getMessage());

            return;
        }

        if ($contact->status === 'blocked') {
            $this->addError('newChatPhone', 'This contact has opted out (blocked). Unblock them under Contacts first.');

            return;
        }

        $conversation = Conversation::withoutGlobalScopes()->firstOrCreate(
            [
                'company_id' => $company->id,
                'whatsapp_phone_number_id' => $sender->id,
                'contact_id' => $contact->id,
            ],
            ['status' => 'open']
        );

        $this->showNewChat = false;
        $this->filter = 'all';
        $this->search = '';
        unset($this->conversations, $this->counts);
        $this->openConversation($conversation->id);
    }

    public function closeConversationPanel(): void
    {
        $this->selectedConversationId = null;
    }

    public function setFilter(string $filter): void
    {
        $this->filter = in_array($filter, ['open', 'unread', 'pending', 'closed', 'all'], true) ? $filter : 'open';
    }

    public function updatedSelectedTemplateId(): void
    {
        $count = $this->selectedTemplate?->bodyPlaceholderCount() ?? 0;
        $this->templateVariables = array_slice(array_pad($this->templateVariables, $count, ''), 0, $count);
    }

    public function setStatus(string $status): void
    {
        if (! in_array($status, ['open', 'pending', 'closed'], true) || ! $this->selectedConversation) {
            return;
        }

        $this->selectedConversation->update(['status' => $status]);
        unset($this->selectedConversation, $this->conversations, $this->counts);
    }

    public function updatedAttachment(): void
    {
        $this->resetErrorBag('attachment');
        $this->validate(['attachment' => ['file', 'max:16384']], [], ['attachment' => 'file']);
    }

    public function removeAttachment(): void
    {
        $this->attachment = null;
        $this->attachmentCaption = '';
        $this->resetErrorBag('attachment');
    }

    public function sendMessage(): void
    {
        $conversation = $this->selectedConversation;
        $body = trim($this->message);

        if (! $conversation || ($body === '' && ! $this->attachment)) {
            return;
        }

        if ($this->attachment) {
            $caption = trim($this->attachmentCaption) !== '' ? trim($this->attachmentCaption) : $body;
            $this->sendAttachment($conversation, $caption);

            return;
        }

        if (mb_strlen($body) > 4096) {
            Notification::make()->title('Messages can be at most 4,096 characters.')->danger()->send();

            return;
        }

        if (! $this->windowClosesAt) {
            Notification::make()
                ->title('The 24-hour reply window is closed')
                ->body('WhatsApp only allows free-text replies within 24 hours of the customer\'s last message. Send an approved template instead.')
                ->warning()
                ->send();

            return;
        }

        $this->queue($conversation, [
            'type' => 'text',
            'body' => $body,
        ]);

        $this->message = '';
    }

    public function sendTemplate(TemplateComponentBuilder $builder): void
    {
        $conversation = $this->selectedConversation;
        $template = $this->selectedTemplate;

        if (! $conversation || ! $template) {
            return;
        }

        $expected = $template->bodyPlaceholderCount();
        $filled = array_filter(array_slice($this->templateVariables, 0, $expected), fn ($v) => trim((string) $v) !== '');

        if (count($filled) < $expected) {
            Notification::make()
                ->title('Fill in the template variables')
                ->body("This template needs {$expected} value(s).")
                ->danger()
                ->send();

            return;
        }

        $contact = $conversation->contact;
        $variables = $builder->personalise($this->templateVariables, $contact ?? new Contact);

        try {
            $components = $builder->build($template, $variables);
        } catch (InvalidArgumentException $e) {
            Notification::make()->title('Fill in the template variables')->body($e->getMessage())->danger()->send();

            return;
        }

        $body = preg_replace_callback(
            '/\{\{\s*(\d+)\s*\}\}/',
            fn ($m) => $variables[(int) $m[1] - 1] ?? $m[0],
            $template->bodyText()
        );

        $this->queue($conversation, [
            'type' => 'template',
            'message_template_id' => $template->id,
            'body' => $body,
            'metadata' => ['template_components' => $components],
        ]);

        $this->selectedTemplateId = null;
        $this->templateVariables = [];
    }

    /**
     * Upload the chosen file to WhatsApp and send it (text becomes the caption).
     */
    protected function sendAttachment(Conversation $conversation, string $caption): void
    {
        $this->validate(['attachment' => ['required', 'file', 'max:16384']], [], ['attachment' => 'file']);

        if (! $this->windowClosesAt) {
            Notification::make()
                ->title('The 24-hour reply window is closed')
                ->body('Files can only be sent within 24 hours of the customer\'s last message. Send an approved template first.')
                ->warning()
                ->send();

            return;
        }

        $sender = $conversation->whatsappPhoneNumber;

        if (! $sender || $sender->status !== 'connected') {
            Notification::make()->title('This conversation\'s WhatsApp number is not connected.')->danger()->send();

            return;
        }

        try {
            $attributes = app(\App\Services\Messaging\MessageMediaService::class)
                ->prepareOutbound($sender, $this->attachment, $caption ?: null);
        } catch (\RuntimeException $e) {
            Notification::make()->title('The file could not be sent')->body($e->getMessage())->danger()->send();

            return;
        }

        $this->queue($conversation, $attributes);

        // WhatsApp does not support captions on audio or stickers: send the
        // text as its own message so it is not lost.
        if ($caption !== '' && $attributes['body'] === null) {
            $this->queue($conversation, ['type' => 'text', 'body' => $caption]);
        }

        $this->attachment = null;
        $this->attachmentCaption = '';
        $this->message = '';
    }

    /**
     * Opt a customer out of (or back into) messages from this company.
     */
    public function toggleBlocked(): void
    {
        $contact = $this->selectedConversation?->contact;

        if (! $contact) {
            return;
        }

        $contact->update(['status' => $contact->status === 'blocked' ? 'active' : 'blocked']);

        Notification::make()
            ->title($contact->status === 'blocked' ? 'Contact opted out — campaigns will skip them' : 'Contact can receive messages again')
            ->success()
            ->send();

        unset($this->selectedConversation, $this->contactDetails);
    }

    /**
     * Queue an outbound message on the conversation's own number.
     */
    protected function queue(Conversation $conversation, array $attributes): void
    {
        $sender = $conversation->whatsappPhoneNumber;

        if (! $sender || $sender->status !== 'connected') {
            Notification::make()->title('This conversation\'s WhatsApp number is not connected.')->danger()->send();

            return;
        }

        $contact = $conversation->contact;

        if (! $contact || $contact->status === 'blocked') {
            Notification::make()->title('This contact is blocked or deleted.')->warning()->send();

            return;
        }

        try {
            app(OutboundMessageService::class)->queue(
                $conversation->company()->first(),
                $sender,
                $contact,
                $attributes,
                auth()->id()
            );
        } catch (SubscriptionRequiredException $e) {
            Notification::make()
                ->title('Message not sent')
                ->body($e->getMessage())
                ->danger()
                ->persistent()
                ->actions(auth()->user()->canManageCompany() ? [Action::make('billing')->label('Go to Billing')->button()->url(Billing::getUrl())] : [])
                ->send();

            return;
        }

        if ($conversation->status !== 'open') {
            $conversation->update(['status' => 'open']);
        }

        unset($this->messages, $this->conversations, $this->selectedConversation);
    }

    protected function openConversation(int $id): void
    {
        $this->showNewChat = false;
        $this->selectedConversationId = $id;
        $this->message = '';
        $this->selectedTemplateId = null;
        $this->templateVariables = [];
        unset($this->selectedConversation, $this->messages, $this->windowClosesAt);

        $conversation = $this->selectedConversation;

        if (! $conversation || $conversation->unread_count === 0) {
            return;
        }

        // Send read receipts to Meta for unread customer messages.
        $unread = Message::query()
            ->where('conversation_id', $conversation->id)
            ->where('direction', 'inbound')
            ->whereNull('read_at')
            ->whereNotNull('whatsapp_message_id')
            ->latest('id')
            ->limit(20)
            ->get();

        $phoneNumber = $conversation->whatsappPhoneNumber;

        foreach ($unread as $inbound) {
            if ($phoneNumber) {
                try {
                    app(MarkMessageAsReadService::class)->handle($phoneNumber, $inbound->whatsapp_message_id);
                } catch (Throwable) {
                    // A failed read receipt must never block the inbox.
                }
            }
        }

        Message::query()
            ->where('conversation_id', $conversation->id)
            ->where('direction', 'inbound')
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        $conversation->forceFill(['unread_count' => 0])->saveQuietly();
        unset($this->conversations, $this->counts);
    }

    // ------------------------------------------------------------------
    // View helpers
    // ------------------------------------------------------------------

    public static function initials(?Contact $contact): string
    {
        $name = trim((string) ($contact?->name ?: $contact?->whatsapp_name));

        if ($name === '') {
            return '#';
        }

        $parts = preg_split('/\s+/', $name);

        return mb_strtoupper(mb_substr($parts[0], 0, 1).(isset($parts[1]) ? mb_substr($parts[1], 0, 1) : ''));
    }

    public static function displayName(?Contact $contact): string
    {
        return $contact?->name ?: ($contact?->whatsapp_name ?: ($contact ? '+'.$contact->phone : 'Unknown'));
    }

    /**
     * A stable pastel colour per contact.
     */
    public static function avatarHue(?Contact $contact): int
    {
        return $contact ? (crc32((string) $contact->phone) % 360) : 150;
    }
}
