<?php

namespace App\Services\Messaging;

use App\Jobs\SendWhatsAppMessageJob;
use App\Models\ApiKey;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Scopes\CompanyScope;
use App\Models\WhatsAppPhoneNumber;
use App\Services\Billing\BillingService;
use App\Support\Phone;
use RuntimeException;

/**
 * Create outbound messages for a company and hand them to the sender job.
 */
class OutboundMessageService
{
    /**
     * Pick the sending number, in this order:
     *  1. the number the request names (must belong to the company and be connected),
     *  2. the API key's own "Send from" number, while it is connected,
     *  3. the company's default sender, then its oldest connected number.
     */
    public function resolveSender(Company $company, int|string|null $phoneNumberId = null, ?ApiKey $key = null): WhatsAppPhoneNumber
    {
        $query = WhatsAppPhoneNumber::withoutGlobalScope(CompanyScope::class)
            ->where('company_id', $company->id)
            ->where('status', 'connected');

        if ($phoneNumberId) {
            // Accept our numeric ID or Meta's phone_number_id.
            $number = (clone $query)
                ->where(fn ($q) => $q->where('id', is_numeric($phoneNumberId) ? (int) $phoneNumberId : 0)
                    ->orWhere('phone_number_id', (string) $phoneNumberId))
                ->first();

            if (! $number) {
                throw new RuntimeException('The requested phone number is not connected to your account.');
            }

            return $number;
        }

        if ($key?->whatsapp_phone_number_id) {
            $number = (clone $query)->whereKey($key->whatsapp_phone_number_id)->first();

            if ($number) {
                return $number;
            }
        }

        $number = $query->orderByDesc('is_default')->orderBy('id')->first();

        if (! $number) {
            throw new RuntimeException('No connected WhatsApp phone number. Connect a number in the dashboard first.');
        }

        return $number;
    }

    public function contactFor(Company $company, string $to, ?string $name = null): Contact
    {
        $phone = Phone::normalize($to, $company->dialCode());

        if (! Phone::isValid($phone)) {
            throw new RuntimeException('The recipient number must be in international format, e.g. 254712345678.');
        }

        $contact = Contact::withoutGlobalScope(CompanyScope::class)
            ->withTrashed()
            ->firstOrCreate(
                ['company_id' => $company->id, 'phone' => $phone],
                ['name' => $name, 'status' => 'active']
            );

        if ($contact->trashed()) {
            $contact->restore();
        }

        if ($name && ! $contact->name) {
            $contact->update(['name' => $name]);
        }

        return $contact;
    }

    /**
     * Create the message and queue it for delivery.
     *
     * @param  array<string, mixed>  $attributes  type, body, message_template_id, metadata, media_*...
     */
    public function queue(
        Company $company,
        WhatsAppPhoneNumber $sender,
        Contact $contact,
        array $attributes,
        ?int $senderUserId = null,
        bool $sendNow = false,
    ): Message {
        app(BillingService::class)->ensureCanSend($company);
        app(BillingService::class)->ensureNumberIncluded($company, $sender);

        $conversation = Conversation::withoutGlobalScope(CompanyScope::class)->firstOrCreate(
            [
                'company_id' => $company->id,
                'whatsapp_phone_number_id' => $sender->id,
                'contact_id' => $contact->id,
            ],
            ['status' => 'open']
        );

        $message = Message::create(array_merge([
            'company_id' => $company->id,
            'conversation_id' => $conversation->id,
            'whatsapp_phone_number_id' => $sender->id,
            'contact_id' => $contact->id,
            'sender_id' => $senderUserId,
            'direction' => 'outbound',
            'status' => 'queued',
            'queued_at' => now(),
        ], $attributes));

        if ($sendNow) {
            SendWhatsAppMessageJob::dispatchSync($message, $sender);
            $message->refresh();

            // Transient failure: keep retrying in the background.
            if ($message->status === 'queued') {
                SendWhatsAppMessageJob::dispatch($message, $sender)->delay(now()->addSeconds(15));
            }

            return $message;
        }

        SendWhatsAppMessageJob::dispatch($message, $sender);

        return $message;
    }
}
