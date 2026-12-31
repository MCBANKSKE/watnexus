<?php

namespace App\Services\Campaign;

use App\Jobs\DispatchCampaignJob;
use App\Jobs\FinalizeCampaignJob;
use App\Jobs\SendWhatsAppMessageJob;
use App\Models\Campaign;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Scopes\CompanyScope;
use App\Models\WhatsAppPhoneNumber;
use App\Services\Billing\BillingService;
use App\Services\Messaging\TemplateComponentBuilder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * Dispatch a campaign (bulk template message) to its recipients.
 *
 * `handle()` validates the campaign and marks it running; the recipient
 * fan-out happens in DispatchCampaignJob (in the background) so very
 * large audiences never block the HTTP request. Each recipient gets its
 * own queued message with personalised template parameters, and a
 * FinalizeCampaignJob completes the campaign once every message has
 * reached a terminal status.
 */
class SendCampaignService
{
    protected const CHUNK_SIZE = 200;

    public function __construct(
        protected TemplateComponentBuilder $builder,
        protected CampaignStatsService $stats,
    ) {}

    /**
     * Validate and start sending a campaign.
     */
    public function handle(Campaign $campaign): Campaign
    {
        if (! $campaign->canBeSent()) {
            throw new RuntimeException('Campaign has already been dispatched.');
        }

        if (Company::find($campaign->company_id)?->isSuspended()) {
            throw new RuntimeException('This account is suspended.');
        }

        if ($company = Company::find($campaign->company_id)) {
            app(BillingService::class)->ensureCanSend($company);
        }

        $template = $campaign->messageTemplate()->withoutGlobalScopes()->first();

        if (! $template?->isApproved()) {
            throw new RuntimeException('Campaign requires a template that Meta has approved.');
        }

        $phoneNumber = $this->resolvePhoneNumber($campaign);

        // Templates are approved per business account, so check the account
        // of the number the campaign sends from.
        if ($template->statusFor($phoneNumber) !== 'approved') {
            throw new RuntimeException("Template \"{$template->name}\" is not approved on the WhatsApp Business Account of {$phoneNumber->phone_number}. Submit it for that number, or send the campaign from a number on the account where it is approved.");
        }

        if ($company) {
            app(BillingService::class)->ensureNumberIncluded($company, $phoneNumber);
        }

        // Fail fast if the variables do not fit the template.
        try {
            $this->builder->build($template, $this->builder->personalise(
                $campaign->template_variables ?? [],
                new Contact(['name' => 'Test', 'phone' => '10000000'])
            ), [], $campaign->settings['header_media_url'] ?? null, $campaign->settings['button_params'] ?? []);
        } catch (InvalidArgumentException $e) {
            throw new RuntimeException($e->getMessage());
        }

        if (! $this->hasRecipients($campaign)) {
            throw new RuntimeException('Add at least one contact or contact list before sending.');
        }

        $campaign->update([
            'status' => 'running',
            'started_at' => now(),
            'whatsapp_phone_number_id' => $phoneNumber->id,
        ]);

        DispatchCampaignJob::dispatch($campaign);

        return $campaign;
    }

    /**
     * Create and queue one message per unique, active recipient.
     * Called from DispatchCampaignJob.
     */
    public function dispatchToRecipients(Campaign $campaign): int
    {
        $template = $campaign->messageTemplate()->withoutGlobalScopes()->firstOrFail();
        $phoneNumber = $this->resolvePhoneNumber($campaign);

        $seen = [];
        $total = 0;

        $process = function ($contacts) use ($campaign, $template, $phoneNumber, &$seen, &$total): void {
            foreach ($contacts as $contact) {
                if (isset($seen[$contact->id])) {
                    continue;
                }

                $seen[$contact->id] = true;

                // Respect opt-outs / blocked contacts.
                if ($contact->status !== 'active') {
                    $this->syncPivot($campaign, $contact, ['status' => 'cancelled', 'error_message' => 'Contact is '.$contact->status.'.']);

                    continue;
                }

                $total++;
                $this->sendToRecipient($campaign, $template, $phoneNumber, $contact);
            }
        };

        $campaign->contacts()->withoutGlobalScopes()
            ->chunkById(self::CHUNK_SIZE, $process, 'contacts.id', 'id');

        foreach ($campaign->contactLists()->withoutGlobalScopes()->get() as $list) {
            $list->contacts()->withoutGlobalScopes()
                ->chunkById(self::CHUNK_SIZE, $process, 'contacts.id', 'id');
        }

        $campaign->update(['total_recipients' => $total]);
        $this->stats->recount($campaign);

        FinalizeCampaignJob::dispatch($campaign)->delay(now()->addSeconds(30));

        return $total;
    }

    /**
     * The campaign's chosen sender, else the company default, else any
     * connected number.
     */
    public function resolvePhoneNumber(Campaign $campaign): WhatsAppPhoneNumber
    {
        $query = WhatsAppPhoneNumber::withoutGlobalScope(CompanyScope::class)
            ->where('company_id', $campaign->company_id)
            ->where('status', 'connected');

        $phoneNumber = $campaign->whatsapp_phone_number_id
            ? (clone $query)->whereKey($campaign->whatsapp_phone_number_id)->first()
            : null;

        $phoneNumber ??= (clone $query)->orderByDesc('is_default')->orderBy('id')->first();

        if (! $phoneNumber) {
            throw new RuntimeException('No connected WhatsApp phone number is available for this campaign.');
        }

        return $phoneNumber;
    }

    protected function hasRecipients(Campaign $campaign): bool
    {
        return $campaign->contacts()->withoutGlobalScopes()->exists()
            || $campaign->contactLists()->withoutGlobalScopes()->whereHas('contacts')->exists();
    }

    /**
     * Persist the recipient message and queue it for delivery.
     */
    protected function sendToRecipient(Campaign $campaign, $template, WhatsAppPhoneNumber $phoneNumber, Contact $contact): void
    {
        $variables = $this->builder->personalise($campaign->template_variables ?? [], $contact);

        try {
            $components = $this->builder->build(
                $template,
                $variables,
                [],
                $campaign->settings['header_media_url'] ?? null,
                $campaign->settings['button_params'] ?? []
            );
        } catch (InvalidArgumentException $e) {
            $this->syncPivot($campaign, $contact, ['status' => 'failed', 'failed_at' => now(), 'error_message' => $e->getMessage()]);

            return;
        }

        $message = DB::transaction(function () use ($campaign, $template, $phoneNumber, $contact, $variables, $components) {
            $message = Message::create([
                'company_id' => $campaign->company_id,
                'conversation_id' => $this->resolveConversationId($campaign, $phoneNumber, $contact),
                'whatsapp_phone_number_id' => $phoneNumber->id,
                'contact_id' => $contact->id,
                'message_template_id' => $template->id,
                'sender_id' => $campaign->created_by,
                'direction' => 'outbound',
                'type' => 'template',
                'status' => 'queued',
                'body' => $this->renderBody($template->bodyText(), $variables),
                'metadata' => [
                    'campaign_id' => $campaign->id,
                    'template_components' => $components,
                ],
                'queued_at' => now(),
            ]);

            $campaign->messages()->attach($message->id);

            $this->syncPivot($campaign, $contact, [
                'status' => 'queued',
                'message_id' => $message->id,
                'queued_at' => now(),
                'error_message' => null,
            ]);

            return $message;
        });

        SendWhatsAppMessageJob::dispatch($message, $phoneNumber);
    }

    /**
     * Human readable copy of what the recipient receives (for the inbox).
     */
    protected function renderBody(string $body, array $variables): string
    {
        return preg_replace_callback(
            '/\{\{\s*(\d+)\s*\}\}/',
            fn ($m) => $variables[(int) $m[1] - 1] ?? $m[0],
            $body
        ) ?? $body;
    }

    protected function resolveConversationId(Campaign $campaign, WhatsAppPhoneNumber $phoneNumber, Contact $contact): int
    {
        return Conversation::withoutGlobalScope(CompanyScope::class)->firstOrCreate(
            [
                'company_id' => $campaign->company_id,
                'whatsapp_phone_number_id' => $phoneNumber->id,
                'contact_id' => $contact->id,
            ],
            ['status' => 'open']
        )->id;
    }

    /**
     * Create or update the campaign_contact pivot row for a recipient.
     */
    protected function syncPivot(Campaign $campaign, Contact $contact, array $attributes): void
    {
        $exists = DB::table('campaign_contact')
            ->where('campaign_id', $campaign->id)
            ->where('contact_id', $contact->id)
            ->exists();

        if ($exists) {
            $campaign->contacts()->updateExistingPivot($contact->id, $attributes);

            return;
        }

        $campaign->contacts()->attach($contact->id, $attributes);
    }
}
