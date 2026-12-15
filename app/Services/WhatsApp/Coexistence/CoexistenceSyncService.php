<?php

namespace App\Services\WhatsApp\Coexistence;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppPhoneNumber;
use App\Services\Billing\BillingService;
use App\Services\WhatsApp\Concerns\InteractsWithWhatsAppApi;
use App\Support\Phone;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * WhatsApp Business app numbers connected by QR ("coexistence"):
 *
 *  - Asks Meta for the app's contacts and up to ~6 months of chat history
 *    (POST /{phone-number-id}/smb_app_data, allowed once, within 24 hours
 *    of connecting; the owner must agree on the phone for history).
 *  - Imports the `history`, `smb_app_state_sync` (contacts) and
 *    `smb_message_echoes` (messages sent from the phone app) webhooks.
 */
class CoexistenceSyncService
{
    use InteractsWithWhatsAppApi;

    public const TYPES = ['contacts' => 'smb_app_state_sync', 'history' => 'history'];

    /** Meta only accepts the sync request this long after onboarding. */
    public const WINDOW_HOURS = 24;

    /* ------------------------------------------------------------------
     | Requesting the sync
     * ----------------------------------------------------------------- */

    public static function isCoexistence(WhatsAppPhoneNumber $number): bool
    {
        $account = $number->whatsappAccount()->withoutGlobalScopes()->first();

        return $account?->connection_method === WhatsAppAccount::METHOD_COEXISTENCE;
    }

    /** @return array<string, mixed> */
    public static function state(WhatsAppPhoneNumber $number): array
    {
        return $number->metadata['coexistence'] ?? [];
    }

    /** When the 24-hour request window ends (null if unknown). */
    public static function windowEndsAt(WhatsAppPhoneNumber $number): ?Carbon
    {
        // Meta counts from when the number was first linked to the platform,
        // which can be earlier than our signup; trust Meta when it says no.
        if ($closed = self::state($number)['window_closed_at'] ?? null) {
            return Carbon::parse($closed);
        }

        $onboarded = self::state($number)['onboarded_at'] ?? null;

        return $onboarded ? Carbon::parse($onboarded)->addHours(self::WINDOW_HOURS) : null;
    }

    public static function canRequest(WhatsAppPhoneNumber $number): bool
    {
        $ends = self::windowEndsAt($number);

        // Unknown connection time (connected before this feature): let them try; Meta decides.
        return self::isCoexistence($number) && ($ends === null || $ends->isFuture());
    }

    /**
     * Call right after a QR (coexistence) signup: contacts first, then history.
     * Meta often refuses the very first try while it finishes setting the
     * number up, so anything refused is retried in the background.
     */
    public function startAfterOnboarding(WhatsAppPhoneNumber $number): array
    {
        $this->updateState($number, ['onboarded_at' => now()->toIso8601String(), 'window_closed_at' => null]);

        if ($this->requestPending($number) === []) {
            return [];
        }

        \App\Jobs\RequestCoexistenceSyncJob::dispatch($number->id)->delay(now()->addMinute());

        return ['WhatsApp was not ready to share this number\'s chats and contacts yet. WatNexus will keep asking automatically over the next hour; approve sharing chat history in the WhatsApp Business app if it asks.'];
    }

    /**
     * The "Sync old chats" button: ask Meta for the phone app's chat history
     * and contacts, and explain plainly what happens next.
     *
     * @return array{status: 'success'|'info'|'warning'|'danger', title: string, body: string}
     */
    public function syncOldChats(WhatsAppPhoneNumber $number): array
    {
        if (! self::isCoexistence($number)) {
            return ['status' => 'info', 'title' => 'No old chats to sync',
                'body' => 'Old chats can only be synced for numbers connected from the WhatsApp Business app (the QR option). This number was set up directly on the WhatsApp Business Platform, so its chats start in WatNexus.'];
        }

        $history = self::state($number)['history']['status'] ?? null;

        if ($history === 'completed') {
            return ['status' => 'info', 'title' => 'Old chats already synced',
                'body' => 'WhatsApp has already sent this number\'s chat history ('.number_format((int) (self::state($number)['history']['messages'] ?? 0)).' messages). New messages, including those sent from the phone app, keep arriving on their own.'];
        }

        if (in_array($history, ['requested', 'importing'], true)) {
            return ['status' => 'info', 'title' => 'Sync already under way',
                'body' => 'WhatsApp is sending the old chats. If nothing appears, open the WhatsApp Business app on the phone and approve sharing chat history. Large histories can take a few hours.'];
        }

        $ends = self::windowEndsAt($number);

        if ($ends && $ends->isPast()) {
            return self::tooLate(self::state($number)['window_closed_at'] ?? null ? null : $ends);
        }

        $errors = $this->requestPending($number);

        if ($errors !== [] && (self::state($number->fresh() ?? $number)['window_closed_at'] ?? null)) {
            return self::tooLate(null);
        }

        if ($errors === []) {
            return ['status' => 'success', 'title' => 'Syncing old chats',
                'body' => 'Open the WhatsApp Business app on the phone and approve sharing chat history if it asks. Up to 6 months of chats and your contacts appear here over the next minutes (large histories can take a few hours).'];
        }

        \App\Jobs\RequestCoexistenceSyncJob::dispatch($number->id)->delay(now()->addMinute());

        return ['status' => 'warning', 'title' => 'WhatsApp isn\'t ready yet',
            'body' => implode(' ', $errors).' WatNexus will keep asking automatically'
                .($ends ? ' until '.$ends->timezone(config('app.timezone'))->format('j M, H:i') : '').'. You can also press Sync old chats again in a few minutes.'];
    }

    /** @return array{status: 'danger', title: string, body: string} */
    protected static function tooLate(?Carbon $endedAt): array
    {
        return ['status' => 'danger', 'title' => 'Too late to sync this number',
            'body' => 'WhatsApp only shares old chats within 24 hours of a number being linked to the WhatsApp Business Platform'
                .($endedAt ? ', and that time passed on '.$endedAt->timezone(config('app.timezone'))->format('j M, H:i') : ', counted from when it was first linked, and that time has passed')
                .'. To sync them: in the WhatsApp Business app go to Settings → Account → Business Platform and disconnect, then in WatNexus open WhatsApp → Connect WhatsApp, choose "Use my WhatsApp Business app", scan the QR code and choose to share chat history. '
                .'WatNexus asks for the chats right away; you can also press Sync old chats. Chats already in WatNexus are kept and not duplicated.'];
    }

    /**
     * Request every sync that hasn't been accepted yet.
     *
     * @return array<int, string> errors, empty when all were accepted
     */
    public function requestPending(WhatsAppPhoneNumber $number): array
    {
        $errors = [];

        foreach (array_keys(self::TYPES) as $type) {
            $status = self::state($number->fresh() ?? $number)[$type]['status'] ?? null;

            // Meta only accepts each sync once; don't ask again once it's under way.
            if (in_array($status, ['requested', 'importing', 'completed', 'declined'], true)) {
                continue;
            }

            try {
                $this->request($number, $type);
            } catch (RuntimeException $e) {
                $errors[] = $e->getMessage();
            }
        }

        return $errors;
    }

    /** Ask Meta to start one sync ("contacts" or "history"). */
    public function request(WhatsAppPhoneNumber $number, string $type): void
    {
        $syncType = self::TYPES[$type] ?? throw new RuntimeException("Unknown sync type {$type}.");

        $response = $this->authenticatedHttp($this->accessTokenFor($number))
            ->post($this->apiBaseUrl().'/'.$number->phone_number_id.'/smb_app_data', [
                'messaging_product' => 'whatsapp',
                'sync_type' => $syncType,
            ]);

        if (! $response->successful()) {
            $error = $response->json('error.error_user_msg') ?? $response->json('error.message') ?? 'HTTP '.$response->status();
            $details = $response->json('error.error_data.details');
            if (is_string($details) && $details !== '' && ! str_contains($error, $details)) {
                $error .= ' ('.$details.')';
            }

            // Keep Meta's full answer (codes and trace id) for support.
            Log::warning('WhatsApp refused a coexistence sync request', [
                'number' => $number->id,
                'sync_type' => $syncType,
                'status' => $response->status(),
                'error' => $response->json('error') ?? $response->body(),
            ]);

            if (str_contains(strtolower((string) $details), 'outside of allowed time window')) {
                $this->updateState($number, ['window_closed_at' => now()->toIso8601String()]);
            }

            $this->updateState($number, [$type => [
                'status' => 'failed',
                'error' => $error,
                'requested_at' => now()->toIso8601String(),
                'attempts' => (int) (self::state($number)[$type]['attempts'] ?? 0) + 1,
            ]]);

            throw new RuntimeException("Could not request {$type} from WhatsApp: {$error}");
        }

        $this->updateState($number, [$type => [
            'status' => 'requested',
            'requested_at' => now()->toIso8601String(),
            'request_id' => $response->json('request_id'),
        ]]);
    }

    /* ------------------------------------------------------------------
     | Webhooks
     * ----------------------------------------------------------------- */

    /** @param array<string, mixed> $value a webhook change value */
    public function handle(array $value): bool
    {
        $number = $this->number($value);

        if (! $number) {
            return isset($value['history']) || isset($value['state_sync']) || isset($value['message_echoes']);
        }

        $handled = false;

        foreach ($value['history'] ?? [] as $chunk) {
            $this->importHistoryChunk($number, $chunk);
            $handled = true;
        }

        if (! empty($value['state_sync'])) {
            $this->importContacts($number, $value['state_sync']);
            $handled = true;
        }

        foreach ($value['message_echoes'] ?? [] as $echo) {
            $this->importMessage($number, $echo, $echo['to'] ?? null, 'outbound', 'business_app', live: true);
            $handled = true;
        }

        return $handled;
    }

    /** @param array<string, mixed> $chunk */
    protected function importHistoryChunk(WhatsAppPhoneNumber $number, array $chunk): void
    {
        if (! empty($chunk['errors'])) {
            $error = $chunk['errors'][0];
            $declined = (int) ($error['code'] ?? 0) === 2593109;
            $this->updateState($number, ['history' => [
                'status' => $declined ? 'declined' : 'failed',
                'error' => $error['error_data']['details'] ?? $error['message'] ?? $error['title'] ?? 'History sync failed',
                'finished_at' => now()->toIso8601String(),
            ] + (self::state($number)['history'] ?? [])]);

            return;
        }

        $imported = 0;
        foreach ($chunk['threads'] ?? [] as $thread) {
            $customer = $thread['id'] ?? null;

            foreach ($thread['messages'] ?? [] as $message) {
                $fromBusiness = $this->isBusiness($number, $message['from'] ?? null);
                $imported += (int) $this->importMessage(
                    $number,
                    $message,
                    $customer ?? ($fromBusiness ? ($message['to'] ?? null) : ($message['from'] ?? null)),
                    $fromBusiness ? 'outbound' : 'inbound',
                    'history',
                );
            }
        }

        $meta = $chunk['metadata'] ?? [];
        $previous = self::state($number)['history'] ?? [];
        $progress = (int) ($meta['progress'] ?? 0);
        $this->updateState($number, ['history' => array_merge($previous, [
            'status' => $progress >= 100 ? 'completed' : 'importing',
            'progress' => max($progress, (int) ($previous['progress'] ?? 0)),
            'phase' => $meta['phase'] ?? null,
            'messages' => (int) ($previous['messages'] ?? 0) + $imported,
            'updated_at' => now()->toIso8601String(),
        ])]);
    }

    /** @param array<int, array<string, mixed>> $items */
    protected function importContacts(WhatsAppPhoneNumber $number, array $items): void
    {
        $billing = app(BillingService::class);
        $company = $number->company()->withoutGlobalScopes()->first();
        $usage = $company ? $billing->usage($company)['contacts'] : ['limit' => null, 'used' => 0];
        $room = $usage['limit'] === null ? PHP_INT_MAX : max(0, $usage['limit'] - $usage['used']);
        $added = 0;
        $skipped = 0;

        foreach ($items as $item) {
            $contact = $item['contact'] ?? null;
            $phone = Phone::normalize((string) ($contact['phone_number'] ?? ''));

            if (($item['type'] ?? 'contact') !== 'contact' || ! $phone) {
                continue;
            }

            $existing = Contact::withoutGlobalScopes()->withTrashed()
                ->where('company_id', $number->company_id)
                ->where(fn ($q) => $q->where('phone', $phone)->orWhere('wa_id', $phone))
                ->first();

            if (($item['action'] ?? 'add') === 'remove') {
                if ($existing) {
                    $existing->update(['metadata' => array_merge($existing->metadata ?? [], ['in_business_app' => false])]);
                }

                continue;
            }

            $name = trim((string) ($contact['full_name'] ?? $contact['first_name'] ?? ''));

            if (! $existing || $existing->trashed()) {
                if ($room <= 0) {
                    $skipped++;

                    continue;
                }
                $room--;
            }

            $record = $existing ?? new Contact(['company_id' => $number->company_id, 'phone' => $phone, 'status' => 'active']);
            $record->company_id = $number->company_id;
            $record->wa_id ??= $phone;
            $record->deleted_at = null;
            // The name saved in the phone's address book wins over nothing; never overwrite a name typed in WatNexus.
            if ($name !== '' && (blank($record->name) || ($record->metadata['name_from_business_app'] ?? false))) {
                $record->name = $name;
                $record->metadata = array_merge($record->metadata ?? [], ['name_from_business_app' => true]);
            }
            $record->metadata = array_merge($record->metadata ?? [], ['in_business_app' => true]);
            $record->save();
            $added++;
        }

        $previous = self::state($number)['contacts'] ?? [];
        $this->updateState($number, ['contacts' => array_merge($previous, [
            'status' => 'completed',
            'contacts' => (int) ($previous['contacts'] ?? 0) + $added,
            'skipped' => (int) ($previous['skipped'] ?? 0) + $skipped,
            'updated_at' => now()->toIso8601String(),
        ])]);
    }

    /**
     * Save one message from history or an echo. Returns true if new.
     *
     * @param  array<string, mixed>  $data
     */
    protected function importMessage(WhatsAppPhoneNumber $number, array $data, ?string $customer, string $direction, string $source, bool $live = false): bool
    {
        $customer = Phone::normalize((string) $customer);
        $id = $data['id'] ?? null;

        if (! $customer || ! $id) {
            return false;
        }

        if (Message::withoutGlobalScopes()->where('whatsapp_message_id', $id)->exists()) {
            return false;
        }

        $conversation = $this->conversation($number, $customer);
        $type = $this->type($data);
        $sentAt = isset($data['timestamp']) && is_numeric($data['timestamp'])
            ? Carbon::createFromTimestamp((int) $data['timestamp'])
            : now();
        $status = $direction === 'inbound' ? 'delivered' : $this->status($data);

        $message = new Message([
            'company_id' => $number->company_id,
            'conversation_id' => $conversation->id,
            'whatsapp_phone_number_id' => $number->id,
            'contact_id' => $conversation->contact_id,
            'direction' => $direction,
            'type' => $type,
            'status' => $status,
            'whatsapp_message_id' => $id,
            'body' => $this->body($data),
            'media_type' => $data[$type]['mime_type'] ?? null,
            'media_filename' => $data['document']['filename'] ?? null,
            'delivered_at' => in_array($status, ['delivered', 'read'], true) ? $sentAt : null,
            'read_at' => $status === 'read' ? $sentAt : null,
            'metadata' => $data + ['source' => $source],
        ]);
        $message->created_at = $sentAt;
        $message->updated_at = now();
        $message->save();

        // Keep the inbox preview on the newest message.
        if (! $conversation->last_message_at || $sentAt->gte($conversation->last_message_at)) {
            $conversation->updateQuietly([
                'last_message' => Conversation::previewFor($message),
                'last_message_at' => $sentAt,
                'last_message_direction' => $direction,
            ]);
        }

        if ($live) {
            \App\Jobs\ForwardEventToCompanyWebhookJob::dispatchFor($message, 'message.sent_from_app');
        }

        return true;
    }

    /* ------------------------------------------------------------------
     | Helpers
     * ----------------------------------------------------------------- */

    protected function conversation(WhatsAppPhoneNumber $number, string $customer): Conversation
    {
        $contact = Contact::withoutGlobalScopes()
            ->where('company_id', $number->company_id)
            ->where(fn ($q) => $q->where('wa_id', $customer)->orWhere('phone', $customer))
            ->first()
            ?? Contact::create(['company_id' => $number->company_id, 'wa_id' => $customer, 'phone' => $customer, 'status' => 'active']);

        if (! $contact->wa_id) {
            $contact->update(['wa_id' => $customer]);
        }

        return Conversation::withoutGlobalScopes()->firstOrCreate(
            ['company_id' => $number->company_id, 'whatsapp_phone_number_id' => $number->id, 'contact_id' => $contact->id],
            ['status' => 'open'],
        );
    }

    protected function number(array $value): ?WhatsAppPhoneNumber
    {
        $id = $value['metadata']['phone_number_id'] ?? null;

        return $id ? WhatsAppPhoneNumber::withoutGlobalScopes()->where('phone_number_id', $id)->first() : null;
    }

    protected function isBusiness(WhatsAppPhoneNumber $number, ?string $from): bool
    {
        $from = Phone::normalize((string) $from);

        return $from !== '' && $from === Phone::normalize((string) $number->phone_number);
    }

    protected function type(array $data): string
    {
        $type = strtolower((string) ($data['type'] ?? 'text'));

        return in_array($type, ['text', 'template', 'image', 'video', 'audio', 'document', 'location', 'interactive', 'sticker'], true) ? $type : 'text';
    }

    protected function body(array $data): ?string
    {
        $type = strtolower((string) ($data['type'] ?? 'text'));

        return match ($type) {
            'text' => $data['text']['body'] ?? null,
            'image', 'video', 'document' => $data[$type]['caption'] ?? null,
            'button' => $data['button']['text'] ?? null,
            'interactive' => $data['interactive']['button_reply']['title'] ?? $data['interactive']['list_reply']['title'] ?? null,
            'location' => trim(($data['location']['name'] ?? '').' '.($data['location']['address'] ?? '')) ?: null,
            'reaction' => isset($data['reaction']['emoji']) ? 'Reacted '.$data['reaction']['emoji'] : null,
            'template' => $data['template']['name'] ?? null,
            'audio', 'sticker' => null,
            default => $data['text']['body'] ?? '['.$type.']',
        };
    }

    /** History tells us how far a message got: SENT / DELIVERED / READ / PLAYED / ERROR / PENDING. */
    protected function status(array $data): string
    {
        return match (strtoupper((string) ($data['history_context']['status'] ?? $data['status'] ?? 'SENT'))) {
            'READ', 'PLAYED' => 'read',
            'DELIVERED' => 'delivered',
            'ERROR', 'FAILED' => 'failed',
            default => 'sent',
        };
    }

    /** @param array<string, mixed> $changes merged into metadata.coexistence */
    protected function updateState(WhatsAppPhoneNumber $number, array $changes): void
    {
        $number->refresh();
        $metadata = $number->metadata ?? [];
        $metadata['coexistence'] = array_merge($metadata['coexistence'] ?? [], $changes);
        $number->forceFill(['metadata' => $metadata])->saveQuietly();
    }

    /** Safe wrapper used from the signup flow. */
    public static function startQuietly(WhatsAppPhoneNumber $number): array
    {
        try {
            return app(self::class)->startAfterOnboarding($number);
        } catch (Throwable $e) {
            Log::warning('Coexistence sync could not start', ['number' => $number->id, 'error' => $e->getMessage()]);

            return [$e->getMessage()];
        }
    }
}
