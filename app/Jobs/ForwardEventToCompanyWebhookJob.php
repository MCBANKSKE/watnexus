<?php

namespace App\Jobs;

use App\Models\Company;
use App\Models\Message;
use App\Models\Scopes\CompanyScope;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * POST a message event to the company's own webhook URL so their
 * systems learn about deliveries, reads, failures and customer replies.
 *
 * Signed with X-WatNexus-Signature: sha256=HMAC_SHA256(body, secret).
 */
class ForwardEventToCompanyWebhookJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public int $timeout = 15;

    /** @var array<int, int> */
    public array $backoff = [10, 60, 300, 900];

    public function __construct(
        public int $messageId,
        public string $event,
    ) {}

    /**
     * Queue the event when the company has a webhook configured.
     */
    public static function dispatchFor(Message $message, string $event): void
    {
        $company = Company::find($message->company_id);

        if (! empty($company?->settings['webhook']['url'])) {
            static::dispatch($message->id, $event);
        }
    }

    public function handle(): void
    {
        $message = Message::withoutGlobalScope(CompanyScope::class)->with([
            'contact' => fn ($q) => $q->withoutGlobalScopes(),
            'whatsappPhoneNumber' => fn ($q) => $q->withoutGlobalScopes(),
        ])->find($this->messageId);

        $company = $message ? Company::find($message->company_id) : null;
        $url = $company?->settings['webhook']['url'] ?? null;

        if (! $message || ! $url) {
            return;
        }

        $payload = [
            'event' => $this->event,
            'created_at' => now()->toIso8601String(),
            'data' => [
                'id' => $message->id,
                'whatsapp_message_id' => $message->whatsapp_message_id,
                'direction' => $message->direction,
                'type' => $message->type,
                'status' => $message->status,
                'from' => $message->isInbound() ? $message->contact?->phone : preg_replace('/\D+/', '', (string) $message->whatsappPhoneNumber?->phone_number),
                'to' => $message->isInbound() ? preg_replace('/\D+/', '', (string) $message->whatsappPhoneNumber?->phone_number) : $message->contact?->phone,
                'contact_name' => $message->contact?->name ?: $message->contact?->whatsapp_name,
                'body' => $message->body,
                'reference' => $message->metadata['reference'] ?? null,
                'otp_reference' => $message->metadata['otp_reference'] ?? null,
                'campaign_id' => $message->metadata['campaign_id'] ?? null,
                'sent_by' => $message->sentBy(),
                'error' => $message->error_message ? ['code' => $message->error_code, 'message' => $message->error_message] : null,
            ],
        ];

        $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $secret = (string) ($company->settings['webhook']['secret'] ?? '');

        $response = Http::timeout(10)
            ->withHeaders([
                'Content-Type' => 'application/json',
                'User-Agent' => 'WatNexus-Webhooks/1.0',
                'X-WatNexus-Event' => $this->event,
                'X-WatNexus-Signature' => 'sha256='.hash_hmac('sha256', $body, $secret),
            ])
            ->withBody($body, 'application/json')
            ->post($url);

        if ($response->failed()) {
            Log::info('Company webhook delivery failed', ['company' => $company->id, 'status' => $response->status()]);
            $this->release($this->backoff[$this->attempts() - 1] ?? 900);
        }
    }
}
