<?php

namespace App\Jobs;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\WebhookEvent;
use App\Models\WhatsAppPhoneNumber;
use App\Services\Messaging\MessageStatusService;
use App\Services\WhatsApp\Calling\CallService;
use App\Services\WhatsApp\Coexistence\CoexistenceSyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Consume a stored webhook event and apply it to our data
 * (message statuses, inbound messages, campaign stats).
 */
class ProcessWebhookEventJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 120; // history chunks from the WhatsApp Business app can be large

    /**
     * @var array<int, int>
     */
    public array $backoff = [15, 60, 300];

    public function __construct(
        public WebhookEvent $event
    ) {}

    public function handle(MessageStatusService $statusService): void
    {
        if ($this->event->status === 'processed') {
            return;
        }

        $this->event->update([
            'status' => 'processing',
            'attempts' => $this->event->attempts + 1,
        ]);

        try {
            $this->dispatchType(
                $this->event->payload,
                $statusService
            );

            $this->event->update([
                'status' => 'processed',
                'processed_at' => now(),
            ]);
        } catch (Throwable $e) {
            Log::warning('Webhook event processing failed', [
                'event' => $this->event->id,
                'error' => $e->getMessage(),
            ]);

            $this->event->update([
                'error_message' => $e->getMessage(),
            ]);

            if ($this->attempts() >= $this->tries) {
                $this->event->update([
                    'status' => 'failed',
                    'failed_at' => now(),
                ]);

                $this->fail($e);

                return;
            }

            $this->release($this->backoff[$this->attempts()] ?? 60);
        }
    }

    /**
     * Route the change to the right handler.
     *
     * @param  array<string, mixed>  $value
     */
    protected function dispatchType(array $value, MessageStatusService $statusService): void
    {
        // WhatsApp Business app (coexistence): chat history, contacts, messages sent from the phone.
        if (isset($value['history']) || isset($value['state_sync']) || isset($value['message_echoes'])) {
            app(CoexistenceSyncService::class)->handle($value);

            return;
        }

        // Template approved / rejected / paused by Meta.
        if (isset($value['message_template_id'], $value['event'])) {
            $this->handleTemplateStatus($value);

            return;
        }

        // WhatsApp voice calls (Business Calling API).
        if (! empty($value['calls'])) {
            app(CallService::class)->handleWebhook($value);

            return;
        }

        if (! empty($value['statuses'])) {
            foreach ($value['statuses'] as $status) {
                ($status['type'] ?? null) === 'call'
                    ? app(CallService::class)->handleStatus($status)
                    : $this->handleStatusUpdate($status, $statusService);
            }
        }

        if (! empty($value['messages'])) {
            foreach ($value['messages'] as $inbound) {
                $this->handleInboundMessage($value, $inbound);
            }
        }
    }

    /**
     * Apply a delivery/read/failed receipt to an outbound message.
     *
     * @param  array<string, mixed>  $statusReceipt
     */
    protected function handleStatusUpdate(
        array $statusReceipt,
        MessageStatusService $statusService
    ): void {
        $whatsappMessageId = $statusReceipt['id'] ?? null;

        if (! $whatsappMessageId) {
            return;
        }

        $message = Message::withoutGlobalScopes()
            ->where('whatsapp_message_id', $whatsappMessageId)
            ->first();

        if (! $message) {
            return;
        }

        $status = strtolower((string) ($statusReceipt['status'] ?? ''));

        $statusService->applyStatus(
            $message,
            $status,
            $whatsappMessageId,
            isset($statusReceipt['errors'][0]['code']) ? (string) $statusReceipt['errors'][0]['code'] : null,
            $statusReceipt['errors'][0]['error_data']['details'] ?? $statusReceipt['errors'][0]['title'] ?? null,
            $statusReceipt
        );
    }

    /**
     * Store an inbound message and ensure its contact + conversation exist.
     *
     * @param  array<string, mixed>  $value
     * @param  array<string, mixed>  $inbound
     */
    protected function handleInboundMessage(array $value, array $inbound): void
    {
        $phoneNumber = $this->phoneNumber($value);

        if (! $phoneNumber) {
            return;
        }

        $waId = $value['contacts'][0]['wa_id'] ?? $inbound['from'] ?? null;

        if (! $waId) {
            return;
        }

        $conversation = $this->resolveConversation($phoneNumber, $waId);

        if ($profileName = $value['contacts'][0]['profile']['name'] ?? null) {
            Contact::withoutGlobalScopes()->whereKey($conversation->contact_id)->update(['whatsapp_name' => $profileName]);
        }

        // Use the time the customer sent it, not when we processed it: after an outage,
        // a lapsed plan or a suspension the inbox keeps the same order as the phone,
        // and the 24-hour reply window is counted the way Meta counts it.
        $sentAt = isset($inbound['timestamp']) && is_numeric($inbound['timestamp'])
            ? Carbon::createFromTimestamp((int) $inbound['timestamp'])->min(now())
            : now();

        $message = Message::withoutGlobalScopes()->firstOrNew(
            ['whatsapp_message_id' => $inbound['id'] ?? null],
            [
                'company_id' => $phoneNumber->company_id,
                'conversation_id' => $conversation->id,
                'whatsapp_phone_number_id' => $phoneNumber->id,
                'contact_id' => $conversation->contact_id,
                'direction' => 'inbound',
                'type' => $this->inboundType($inbound),
                'status' => 'delivered',
                'body' => $this->inboundBody($inbound),
                'media_type' => $inbound[$this->inboundType($inbound)]['mime_type'] ?? null,
                'media_filename' => $inbound['document']['filename'] ?? null,
                'delivered_at' => $sentAt,
                'metadata' => $inbound,
            ]
        );

        if (! $message->exists) {
            $message->created_at = $sentAt;
            $message->save();
        }

        if (! $message->wasRecentlyCreated) {
            return;
        }

        $this->applyOptOutKeyword($conversation->contact_id, $message);
        $this->applyCallPermission($conversation->contact_id, $inbound);

        ForwardEventToCompanyWebhookJob::dispatchFor($message, 'message.received');

        $newest = ! $conversation->last_message_at || $sentAt->gte($conversation->last_message_at);
        $conversation->updateQuietly(array_merge(['unread_count' => $conversation->unread_count + 1], $newest ? [
            'last_message' => Conversation::previewFor($message),
            'last_message_at' => $sentAt,
            'last_message_direction' => 'inbound',
        ] : []));
    }

    /** Replies that opt a contact out of, or back in to, the business's messages. */
    public const OPT_OUT_KEYWORDS = ['STOP', 'STOP ALL', 'UNSUBSCRIBE', 'OPT OUT', 'OPTOUT'];

    public const OPT_IN_KEYWORDS = ['START', 'UNSTOP', 'OPT IN', 'OPTIN'];

    /**
     * A reply of just "STOP" blocks the contact, so campaigns and the API skip them.
     * "START" unblocks them, but only when it was a STOP reply that blocked them,
     * never a block the business set by hand.
     */
    protected function applyOptOutKeyword(int $contactId, Message $message): void
    {
        if ($message->type !== 'text' || ! is_string($message->body)) {
            return;
        }

        $word = strtoupper(trim(preg_replace('/\s+/', ' ', $message->body), " \t\n\r\0\x0B.!"));
        $contact = Contact::withoutGlobalScopes()->find($contactId);

        if (! $contact) {
            return;
        }

        $metadata = $contact->metadata ?? [];

        if (in_array($word, self::OPT_OUT_KEYWORDS, true) && $contact->status !== 'blocked') {
            $metadata['opted_out_by'] = 'keyword';
            $metadata['opted_out_at'] = now()->toIso8601String();
            $contact->forceFill(['status' => 'blocked', 'metadata' => $metadata])->save();
        } elseif (in_array($word, self::OPT_IN_KEYWORDS, true)
            && $contact->status === 'blocked'
            && ($metadata['opted_out_by'] ?? null) === 'keyword') {
            unset($metadata['opted_out_by'], $metadata['opted_out_at']);
            $contact->forceFill(['status' => 'active', 'metadata' => $metadata])->save();
        }
    }

    /** The customer answered "allow calls?" — remember it (WhatsApp lets us call for 7 days, or always). */
    protected function applyCallPermission(int $contactId, array $inbound): void
    {
        $reply = $inbound['interactive']['call_permission_reply'] ?? null;

        if (($inbound['interactive']['type'] ?? null) !== 'call_permission_reply' || ! $reply) {
            return;
        }

        $contact = Contact::withoutGlobalScopes()->find($contactId);

        if (! $contact) {
            return;
        }

        $metadata = $contact->metadata ?? [];
        $metadata['call_permission'] = [
            'response' => $reply['response'] ?? null,
            'permanent' => (bool) ($reply['is_permanent'] ?? false),
            'expires_at' => isset($reply['expiration_timestamp']) ? Carbon::createFromTimestamp((int) $reply['expiration_timestamp'])->toIso8601String() : null,
            'at' => now()->toIso8601String(),
        ];
        $contact->forceFill(['metadata' => $metadata])->save();
    }

    protected function phoneNumber(array $value): ?WhatsAppPhoneNumber
    {
        $phoneNumberId = $value['metadata']['phone_number_id'] ?? null;

        return $phoneNumberId
            ? WhatsAppPhoneNumber::withoutGlobalScopes()
                ->where('phone_number_id', $phoneNumberId)
                ->first()
            : null;
    }

    /**
     * Find the inbound WhatsApp user; create a contact + conversation if needed.
     */
    protected function resolveConversation(
        WhatsAppPhoneNumber $phoneNumber,
        string $waId
    ): Conversation {
        // Match an existing contact by WhatsApp ID or phone number
        // (contacts created via the API/imports only have a phone).
        $contact = Contact::withoutGlobalScopes()
            ->where('company_id', $phoneNumber->company_id)
            ->where(fn ($q) => $q->where('wa_id', $waId)->orWhere('phone', $waId))
            ->first();

        if ($contact) {
            if (! $contact->wa_id) {
                $contact->update(['wa_id' => $waId]);
            }
        } else {
            $contact = Contact::create([
                'company_id' => $phoneNumber->company_id,
                'wa_id' => $waId,
                'phone' => $waId,
                'status' => 'active',
            ]);
        }

        return Conversation::withoutGlobalScopes()->firstOrCreate(
            [
                'company_id' => $phoneNumber->company_id,
                'whatsapp_phone_number_id' => $phoneNumber->id,
                'contact_id' => $contact->id,
            ],
            ['status' => 'open']
        );
    }

    /**
     * @param  array<string, mixed>  $inbound
     */
    protected function inboundType(array $inbound): string
    {
        $type = strtolower((string) ($inbound['type'] ?? 'text'));

        return in_array($type, [
            'text', 'template', 'image', 'video', 'audio',
            'document', 'location', 'interactive', 'sticker',
        ], true)
            ? $type
            : 'text';
    }

    /**
     * @param  array<string, mixed>  $inbound
     */
    protected function inboundBody(array $inbound): ?string
    {
        return match (strtolower((string) ($inbound['type'] ?? 'text'))) {
            'text' => $inbound['text']['body'] ?? null,
            'image', 'video', 'document' => $inbound[$inbound['type']]['caption'] ?? null,
            'button' => $inbound['button']['text'] ?? null,
            'interactive' => $inbound['interactive']['button_reply']['title']
                ?? $inbound['interactive']['list_reply']['title']
                ?? (($inbound['interactive']['type'] ?? null) === 'call_permission_reply'
                    ? (($inbound['interactive']['call_permission_reply']['response'] ?? '') === 'accept' ? '✅ Allowed calls' : '❌ Declined calls')
                    : null),
            default => null,
        };
    }

    /**
     * Apply a message_template_status_update webhook.
     *
     * @param  array<string, mixed>  $value
     */
    protected function handleTemplateStatus(array $value): void
    {
        $status = match (strtoupper((string) $value['event'])) {
            'APPROVED' => 'approved',
            'REJECTED' => 'rejected',
            'PAUSED' => 'paused',
            'DISABLED', 'PENDING_DELETION', 'ARCHIVED' => 'disabled',
            default => 'pending',
        };

        $metaId = (string) $value['message_template_id'];
        $reason = ($value['reason'] ?? 'NONE') !== 'NONE' ? $value['reason'] : null;

        // The id may be the row's latest copy or one kept per business account.
        $templates = MessageTemplate::withoutGlobalScopes()
            ->where('whatsapp_template_id', $metaId)
            ->orWhere('metadata', 'like', '%"'.$metaId.'"%')
            ->get();

        foreach ($templates as $template) {
            $accountId = collect($template->accountStatuses())
                ->search(fn ($a) => (string) ($a['template_id'] ?? '') === $metaId);

            if ($accountId === false && $template->whatsapp_template_id !== $metaId) {
                continue;
            }

            if ($accountId !== false) {
                $template->recordAccount((int) $accountId, $metaId, $status, false);
            } else {
                $template->status = $status;
            }

            $template->rejection_reason = $reason;
            $template->synced_at = now();
            $template->save();
        }
    }
}
