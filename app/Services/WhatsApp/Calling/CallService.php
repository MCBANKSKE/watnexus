<?php

namespace App\Services\WhatsApp\Calling;

use App\Models\Call;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\User;
use App\Models\WhatsAppPhoneNumber;
use App\Services\WhatsApp\Concerns\InteractsWithWhatsAppApi;
use App\Support\Phone;
use App\Support\Realtime\Live;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * WhatsApp voice calls through the WhatsApp Business Calling API.
 *
 * Audio flows browser ⇄ Meta over WebRTC; WatNexus only relays the SDP
 * offer/answer and tells Meta to pre-accept, accept, reject or end a call.
 *
 * Customer calls the business:  webhook "connect" (SDP offer) → browser answers
 *   → pre_accept + accept with the SDP answer → webhook "terminate" at the end.
 * Business calls the customer:  browser makes an SDP offer → "connect" action
 *   → webhook "connect" carries Meta's SDP answer → status RINGING/ACCEPTED/REJECTED
 *   → webhook "terminate". The customer must have allowed calls first.
 */
class CallService
{
    use InteractsWithWhatsAppApi;

    // ------------------------------------------------------------------
    // Webhooks
    // ------------------------------------------------------------------

    /** `calls` webhook field. */
    public function handleWebhook(array $value): void
    {
        $number = $this->number($value);

        if (! $number) {
            return;
        }

        foreach ($value['calls'] ?? [] as $event) {
            match ($event['event'] ?? null) {
                'connect' => $this->connected($number, $value, $event),
                'terminate' => $this->terminated($event),
                default => null,
            };
        }
    }

    /** Call status receipts (business-initiated calls), sent like message statuses with type "call". */
    public function handleStatus(array $status): void
    {
        $call = Call::withoutGlobalScopes()->where('wa_call_id', $status['id'] ?? '')->first();

        if (! $call || ! $call->isLive()) {
            return;
        }

        match (strtoupper($status['status'] ?? '')) {
            'ACCEPTED' => $call->update(['status' => 'answered', 'answered_at' => $call->answered_at ?? now()]),
            'REJECTED' => $call->update(['status' => 'rejected', 'ended_at' => now()]),
            default => null, // RINGING: already ringing
        };

        Live::call($call);
    }

    protected function connected(WhatsAppPhoneNumber $number, array $value, array $event): void
    {
        $callId = $event['id'] ?? null;

        if (! $callId) {
            return;
        }

        $existing = Call::withoutGlobalScopes()->where('wa_call_id', $callId)->first();

        // Our own outgoing call: Meta's SDP answer arrives here.
        if ($existing) {
            if (($event['session']['sdp_type'] ?? null) === 'answer') {
                $existing->update(['answer_sdp' => $event['session']['sdp']]);
                Live::call($existing);
            }

            return;
        }

        $waId = $value['contacts'][0]['wa_id'] ?? $event['from'] ?? null;

        if (! $waId) {
            return;
        }

        [$contact, $conversation] = $this->contactAndConversation($number, $waId, $value['contacts'][0]['profile']['name'] ?? null);

        $call = Call::create([
            'company_id' => $number->company_id,
            'whatsapp_phone_number_id' => $number->id,
            'contact_id' => $contact->id,
            'conversation_id' => $conversation->id,
            'wa_call_id' => $callId,
            'direction' => 'inbound',
            'status' => 'ringing',
            'offer_sdp' => $event['session']['sdp'] ?? null,
            'created_at' => isset($event['timestamp']) ? Carbon::createFromTimestamp((int) $event['timestamp']) : now(),
        ]);

        Live::call($call);
        Live::inbox($number->company_id, $conversation->id, 'call');
    }

    protected function terminated(array $event): void
    {
        $call = Call::withoutGlobalScopes()->where('wa_call_id', $event['id'] ?? '')->first();

        if (! $call || in_array($call->status, ['ended', 'missed', 'rejected', 'failed'], true)) {
            return;
        }

        $duration = isset($event['duration']) ? (int) $event['duration'] : null;
        $failed = strtoupper($event['status'] ?? '') === 'FAILED';

        $call->update([
            'status' => match (true) {
                $call->status === 'answered' || $duration > 0 => 'ended',
                $failed && $call->direction === 'outbound' => 'failed',
                $call->direction === 'inbound' => 'missed',
                default => 'rejected', // our call was not picked up
            },
            'duration' => $duration ?? ($call->answered_at ? now()->diffInSeconds($call->answered_at, true) : null),
            'ended_at' => now(),
        ]);

        Live::call($call);
        Live::inbox($call->company_id, $call->conversation_id, 'call');
    }

    // ------------------------------------------------------------------
    // Actions from the browser
    // ------------------------------------------------------------------

    /**
     * Answer a ringing call with the browser's SDP answer. Only the first
     * agent wins; the others see who took it.
     */
    public function accept(Call $call, User $user, string $sdp): Call
    {
        $claimed = DB::table('calls')->where('id', $call->id)->where('status', 'ringing')->whereNull('answered_by')
            ->update(['answered_by' => $user->id, 'updated_at' => now()]);

        if (! $claimed) {
            throw new RuntimeException($call->fresh()->answered_by ? 'Someone else already answered this call.' : 'This call has ended.');
        }

        $number = $call->whatsappPhoneNumber;

        try {
            $this->action($number, ['call_id' => $call->wa_call_id, 'action' => 'pre_accept', 'session' => ['sdp_type' => 'answer', 'sdp' => $sdp]]);
            $this->action($number, ['call_id' => $call->wa_call_id, 'action' => 'accept', 'session' => ['sdp_type' => 'answer', 'sdp' => $sdp]]);
        } catch (RuntimeException $e) {
            $call->update(['answered_by' => null, 'status' => 'failed', 'error' => $e->getMessage(), 'ended_at' => now()]);
            Live::call($call);

            throw $e;
        }

        $call->update(['status' => 'answered', 'answer_sdp' => $sdp, 'answered_at' => now()]);
        Live::call($call);

        return $call;
    }

    public function reject(Call $call): void
    {
        if ($call->status !== 'ringing') {
            return;
        }

        $call->update(['status' => 'rejected', 'ended_at' => now()]);
        Live::call($call);

        rescue(fn () => $this->action($call->whatsappPhoneNumber, ['call_id' => $call->wa_call_id, 'action' => 'reject']), report: false);
    }

    public function hangUp(Call $call): void
    {
        if (! $call->isLive()) {
            return;
        }

        $call->update([
            'status' => $call->status === 'answered' ? 'ended' : ($call->direction === 'outbound' ? 'rejected' : 'missed'),
            'ended_at' => now(),
            'duration' => $call->answered_at ? now()->diffInSeconds($call->answered_at, true) : null,
        ]);
        Live::call($call);
        Live::inbox($call->company_id, $call->conversation_id, 'call');

        rescue(fn () => $this->action($call->whatsappPhoneNumber, ['call_id' => $call->wa_call_id, 'action' => 'terminate']), report: false);
    }

    /** Call a customer from the browser (they must have allowed calls from this business). */
    public function start(Conversation $conversation, User $user, string $sdpOffer): Call
    {
        $number = $conversation->whatsappPhoneNumber;
        $contact = $conversation->contact;

        if (! $number || $number->status !== 'connected') {
            throw new RuntimeException('This chat\'s WhatsApp number is not connected.');
        }

        if (! $contact || $contact->status === 'blocked') {
            throw new RuntimeException('This contact is blocked or deleted.');
        }

        $response = $this->action($number, [
            'to' => Phone::normalize($contact->wa_id ?: $contact->phone),
            'action' => 'connect',
            'session' => ['sdp_type' => 'offer', 'sdp' => $sdpOffer],
        ]);

        $callId = $response['calls'][0]['id'] ?? null;

        if (! $callId) {
            throw new RuntimeException('WhatsApp did not start the call.');
        }

        $call = Call::create([
            'company_id' => $conversation->company_id,
            'whatsapp_phone_number_id' => $number->id,
            'contact_id' => $contact->id,
            'conversation_id' => $conversation->id,
            'wa_call_id' => $callId,
            'direction' => 'outbound',
            'status' => 'ringing',
            'offer_sdp' => $sdpOffer,
            'started_by' => $user->id,
            'answered_by' => $user->id,
        ]);

        Live::call($call);

        return $call;
    }

    /** Ask the customer to allow calls from this business (an interactive message in the chat). */
    public function permissionRequestAttributes(): array
    {
        return [
            'type' => 'interactive',
            'body' => 'We would like to call you on WhatsApp. Tap Allow to let us call you.',
            'metadata' => ['interactive' => [
                'type' => 'call_permission_request',
                'action' => ['name' => 'call_permission_request'],
                'body' => ['text' => 'We would like to call you on WhatsApp. Tap Allow to let us call you.'],
            ]],
        ];
    }

    /** Turn calling on for a number (customers then see the call button in WhatsApp). */
    public function enable(WhatsAppPhoneNumber $number, bool $on = true): void
    {
        $response = $this->authenticatedHttp($this->accessTokenFor($number))
            ->post($this->apiBaseUrl().'/'.$number->phone_number_id.'/settings', [
                'calling' => [
                    'status' => $on ? 'ENABLED' : 'DISABLED',
                    'call_icon_visibility' => 'DEFAULT',
                    'callback_permission_status' => 'ENABLED',
                ],
            ]);

        $this->ensureSuccessful($response, $on ? 'Could not turn on WhatsApp calls' : 'Could not turn off WhatsApp calls');

        $metadata = $number->metadata ?? [];
        $metadata['calling_enabled'] = $on;
        $number->forceFill(['metadata' => $metadata])->save();
    }

    // ------------------------------------------------------------------

    protected function action(?WhatsAppPhoneNumber $number, array $payload): array
    {
        if (! $number) {
            throw new RuntimeException('This call\'s WhatsApp number was removed.');
        }

        $response = $this->authenticatedHttp($this->accessTokenFor($number))
            ->post($this->apiBaseUrl().'/'.$number->phone_number_id.'/calls', ['messaging_product' => 'whatsapp'] + $payload);

        $this->ensureSuccessful($response, 'WhatsApp refused the call action');

        return $response->json() ?? [];
    }

    protected function number(array $value): ?WhatsAppPhoneNumber
    {
        $id = $value['metadata']['phone_number_id'] ?? null;

        return $id ? WhatsAppPhoneNumber::withoutGlobalScopes()->where('phone_number_id', $id)->first() : null;
    }

    /** @return array{0: Contact, 1: Conversation} */
    protected function contactAndConversation(WhatsAppPhoneNumber $number, string $waId, ?string $profileName): array
    {
        $contact = Contact::withoutGlobalScopes()
            ->where('company_id', $number->company_id)
            ->where(fn ($q) => $q->where('wa_id', $waId)->orWhere('phone', $waId))
            ->first()
            ?? Contact::create(['company_id' => $number->company_id, 'wa_id' => $waId, 'phone' => $waId, 'status' => 'active']);

        if ($profileName && ! $contact->whatsapp_name) {
            $contact->forceFill(['whatsapp_name' => $profileName])->save();
        }

        $conversation = Conversation::withoutGlobalScopes()->firstOrCreate(
            ['company_id' => $number->company_id, 'whatsapp_phone_number_id' => $number->id, 'contact_id' => $contact->id],
            ['status' => 'open']
        );

        return [$contact, $conversation];
    }
}
