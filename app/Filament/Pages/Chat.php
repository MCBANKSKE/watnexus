<?php

namespace App\Filament\Pages;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\WhatsAppPhoneNumber;
use App\Services\Messaging\OutboundMessageService;
use App\Services\Messaging\TemplateComponentBuilder;
use App\Services\WhatsApp\Messaging\MarkMessageAsReadService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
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
    protected string $view = 'filament.admin.pages.chat';

    protected static ?string $navigationLabel = 'Chat';

    protected static ?string $title = 'Chat';

    protected static string|UnitEnum|null $navigationGroup = 'Messaging';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?int $navigationSort = 5;

    #[Locked]
    public ?int $selectedConversationId = null;

    public string $message = '';

    public string $search = '';

    public string $filter = 'open';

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

        // Latest 200 messages, oldest first.
        return Message::query()
            ->where('conversation_id', $conversation->id)
            ->with(['messageTemplate:id,name', 'sender:id,name'])
            ->latest('id')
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

    public function sendMessage(): void
    {
        $conversation = $this->selectedConversation;
        $body = trim($this->message);

        if (! $conversation || $body === '') {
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

        app(OutboundMessageService::class)->queue(
            $conversation->company()->first(),
            $sender,
            $contact,
            $attributes,
            auth()->id()
        );

        if ($conversation->status !== 'open') {
            $conversation->update(['status' => 'open']);
        }

        unset($this->messages, $this->conversations, $this->selectedConversation);
    }

    protected function openConversation(int $id): void
    {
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
