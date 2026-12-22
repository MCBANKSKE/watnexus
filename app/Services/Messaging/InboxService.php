<?php

namespace App\Services\Messaging;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\WhatsAppPhoneNumber;
use App\Services\WhatsApp\Messaging\MarkMessageAsReadService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use RuntimeException;
use Throwable;

/**
 * Inbox rules shared by the web chat and the mobile app: listing and
 * filtering chats, the 24-hour reply window, read receipts and replies.
 *
 * Queries rely on the CompanyScope, so set the CompanyContext first.
 */
class InboxService
{
    public const STATUSES = ['open', 'pending', 'closed'];

    public const FILTERS = ['open', 'unread', 'pending', 'closed', 'all'];

    public function __construct(
        protected OutboundMessageService $outbound,
        protected TemplateComponentBuilder $builder,
    ) {}

    /**
     * Conversations, newest first, optionally on one WhatsApp number, in
     * one status tab and matching a search term.
     */
    public function conversations(?int $numberId = null, string $filter = 'all', string $search = ''): Builder
    {
        $search = trim($search);

        return $this->forNumber($numberId)
            ->with(['contact' => fn ($q) => $q->withTrashed(), 'whatsappPhoneNumber'])
            ->when($filter === 'unread', fn ($q) => $q->where('unread_count', '>', 0))
            ->when(in_array($filter, self::STATUSES, true), fn ($q) => $q->where('status', $filter))
            ->when($search !== '', function ($q) use ($search) {
                $term = '%'.$search.'%';
                $digits = preg_replace('/\D+/', '', $search);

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

    /**
     * Number of chats in each status tab.
     *
     * @return array<string, int>
     */
    public function counts(?int $numberId = null): array
    {
        $q = fn () => $this->forNumber($numberId);

        return [
            'open' => $q()->where('status', 'open')->count(),
            'unread' => $q()->where('unread_count', '>', 0)->count(),
            'pending' => $q()->where('status', 'pending')->count(),
            'closed' => $q()->where('status', 'closed')->count(),
            'all' => $q()->count(),
        ];
    }

    /**
     * The company's WhatsApp numbers, each with `unread_chats` set.
     *
     * @return \Illuminate\Support\Collection<int, WhatsAppPhoneNumber>
     */
    public function numbers(): \Illuminate\Support\Collection
    {
        $unread = Conversation::query()
            ->where('unread_count', '>', 0)
            ->selectRaw('whatsapp_phone_number_id, count(*) as total')
            ->groupBy('whatsapp_phone_number_id')
            ->pluck('total', 'whatsapp_phone_number_id');

        return WhatsAppPhoneNumber::query()
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get()
            ->each(fn ($n) => $n->setAttribute('unread_chats', (int) ($unread[$n->id] ?? 0)));
    }

    public function forNumber(?int $numberId): Builder
    {
        return Conversation::query()
            ->when($numberId, fn ($q) => $q->where('whatsapp_phone_number_id', $numberId));
    }

    /**
     * When the customer's 24-hour service window closes (null if closed).
     */
    public function windowClosesAt(Conversation $conversation): ?Carbon
    {
        $lastInbound = Message::query()
            ->where('conversation_id', $conversation->id)
            ->where('direction', 'inbound')
            ->max('created_at');

        if (! $lastInbound) {
            return null;
        }

        $closes = Carbon::parse($lastInbound)->addDay();

        return $closes->isFuture() ? $closes : null;
    }

    /**
     * Mark the customer's messages as read here and on WhatsApp (blue ticks).
     */
    public function markRead(Conversation $conversation): void
    {
        if ($conversation->unread_count === 0) {
            return;
        }

        $phoneNumber = $conversation->whatsappPhoneNumber;

        if ($phoneNumber) {
            $unread = Message::query()
                ->where('conversation_id', $conversation->id)
                ->where('direction', 'inbound')
                ->whereNull('read_at')
                ->whereNotNull('whatsapp_message_id')
                ->latest('id')
                ->limit(20)
                ->pluck('whatsapp_message_id');

            foreach ($unread as $whatsappMessageId) {
                try {
                    app(MarkMessageAsReadService::class)->handle($phoneNumber, $whatsappMessageId);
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
        \App\Support\Realtime\Live::inbox($conversation->company_id, $conversation->id, 'read');
    }

    /**
     * Reply with free text (only inside the 24-hour window).
     *
     * @throws RuntimeException with a message safe to show the user
     */
    public function sendText(Conversation $conversation, string $body, ?int $userId): Message
    {
        $body = trim($body);

        if ($body === '') {
            throw new RuntimeException('Type a message first.');
        }

        if (mb_strlen($body) > 4096) {
            throw new RuntimeException('Messages can be at most 4,096 characters.');
        }

        if (! $this->windowClosesAt($conversation)) {
            throw new RuntimeException('The 24-hour reply window is closed. Send an approved template instead; once the customer replies you can chat freely again.');
        }

        return $this->queue($conversation, ['type' => 'text', 'body' => $body], $userId);
    }

    /**
     * Send an approved template (works at any time).
     *
     * @param  array<int, string>  $values  body variables in order
     *
     * @throws RuntimeException with a message safe to show the user
     */
    public function sendTemplate(Conversation $conversation, MessageTemplate $template, array $values, ?int $userId): Message
    {
        if ($template->status !== 'approved') {
            throw new RuntimeException('This template is not approved by WhatsApp yet.');
        }

        $expected = $template->bodyPlaceholderCount();
        $values = array_values(array_map(fn ($v) => trim((string) $v), $values));
        $filled = array_filter(array_slice($values, 0, $expected), fn ($v) => $v !== '');

        if (count($filled) < $expected) {
            throw new RuntimeException("This template needs {$expected} value(s).");
        }

        $variables = $this->builder->personalise($values, $conversation->contact ?? new Contact);

        try {
            $components = $this->builder->build($template, $variables);
        } catch (\InvalidArgumentException $e) {
            throw new RuntimeException($e->getMessage());
        }

        $body = preg_replace_callback(
            '/\{\{\s*(\d+)\s*\}\}/',
            fn ($m) => $variables[(int) $m[1] - 1] ?? $m[0],
            $template->bodyText()
        );

        return $this->queue($conversation, [
            'type' => 'template',
            'message_template_id' => $template->id,
            'body' => $body,
            'metadata' => ['template_components' => $components],
        ], $userId);
    }

    /**
     * Send a photo, video, voice note or document (inside the 24-hour
     * window). Audio and stickers can't carry a caption on WhatsApp, so the
     * caption then goes out as its own text message.
     *
     * @return list<Message>
     *
     * @throws RuntimeException with a message safe to show the user
     */
    public function sendMedia(Conversation $conversation, \Illuminate\Http\UploadedFile $file, ?string $caption, ?int $userId): array
    {
        $caption = trim((string) $caption);

        if (! $this->windowClosesAt($conversation)) {
            throw new RuntimeException('Files can only be sent within 24 hours of the customer\'s last message. Send an approved template first.');
        }

        $sender = $conversation->whatsappPhoneNumber;

        if (! $sender || $sender->status !== 'connected') {
            throw new RuntimeException('This conversation\'s WhatsApp number is not connected.');
        }

        $attributes = app(MessageMediaService::class)->prepareOutbound($sender, $file, $caption !== '' ? $caption : null);
        $sent = [$this->queue($conversation, $attributes, $userId)];

        if ($caption !== '' && $attributes['body'] === null) {
            $sent[] = $this->queue($conversation, ['type' => 'text', 'body' => $caption], $userId);
        }

        return $sent;
    }

    /**
     * Queue an outbound message on the conversation's own number.
     */
    public function queue(Conversation $conversation, array $attributes, ?int $userId): Message
    {
        $sender = $conversation->whatsappPhoneNumber;

        if (! $sender || $sender->status !== 'connected') {
            throw new RuntimeException('This conversation\'s WhatsApp number is not connected.');
        }

        $contact = $conversation->contact;

        if (! $contact || $contact->status === 'blocked') {
            throw new RuntimeException('This contact is blocked or deleted.');
        }

        $message = $this->outbound->queue($conversation->company()->first(), $sender, $contact, $attributes, $userId);

        if ($conversation->status !== 'open') {
            $conversation->update(['status' => 'open']);
        }

        return $message;
    }
}
