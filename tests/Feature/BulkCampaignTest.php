<?php

namespace Tests\Feature;

use App\Jobs\ProcessWebhookEventJob;
use App\Models\Campaign;
use App\Models\Company;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppPhoneNumber;
use App\Services\ApiKey\ApiKeyService;
use App\Services\Campaign\SendCampaignService;
use App\Services\Contacts\ContactImportService;
use App\Support\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BulkCampaignTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected User $user;

    protected WhatsAppPhoneNumber $number;

    protected MessageTemplate $template;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.whatsapp.api_url', 'https://graph.example.test');
        config()->set('services.whatsapp.graph_version', 'v1.0');

        $this->company = Company::create(['name' => 'Acme', 'status' => 'active']);
        $this->user = User::factory()->create(['is_superadmin' => true]);
        $this->user->attachToCompany($this->company, 'admin');

        $account = WhatsAppAccount::create([
            'company_id' => $this->company->id, 'business_account_id' => 'waba-1',
            'name' => 'Acme', 'status' => 'connected', 'access_token' => 'tok',
        ]);

        $this->number = WhatsAppPhoneNumber::create([
            'company_id' => $this->company->id, 'whatsapp_account_id' => $account->id,
            'phone_number_id' => 'pn-1', 'phone_number' => '+254 700 000000', 'status' => 'connected', 'is_default' => true,
        ]);

        $this->template = MessageTemplate::create([
            'company_id' => $this->company->id, 'name' => 'promo', 'category' => 'marketing',
            'language' => 'en', 'status' => 'approved', 'body' => 'Hi {{1}}, use code {{2}}',
        ]);
    }

    protected function apiKey(): string
    {
        return app(ApiKeyService::class)->generate($this->company, $this->user, 'Test', ['*'])['plain_text_key'];
    }

    public function test_campaign_sends_personalised_template_to_every_active_recipient_and_tracks_delivery(): void
    {
        $sequence = 0;
        Http::fake([
            'https://graph.example.test/v1.0/pn-1/messages' => function () use (&$sequence) {
                $sequence++;

                return Http::response(['messages' => [['id' => 'wamid.MSG'.$sequence]]]);
            },
        ]);

        $list = ContactList::create(['company_id' => $this->company->id, 'name' => 'VIP', 'is_active' => true]);
        $jane = Contact::create(['company_id' => $this->company->id, 'name' => 'Jane Doe', 'phone' => '+254 711 000001']);
        $john = Contact::create(['company_id' => $this->company->id, 'name' => 'John', 'phone' => '254711000002']);
        $blocked = Contact::create(['company_id' => $this->company->id, 'name' => 'Opted Out', 'phone' => '254711000003', 'status' => 'blocked']);
        $list->contacts()->attach([$jane->id, $john->id, $blocked->id]);

        $key = $this->apiKey();

        $campaignId = $this->withToken($key)->postJson('/api/v1/campaigns', [
            'name' => 'Launch',
            'message_template_id' => $this->template->id,
            'template_variables' => ['{{contact.first_name}}', 'SALE20'],
            'contact_list_ids' => [$list->id],
            'contact_ids' => [$jane->id], // duplicate on purpose
        ])->assertCreated()->json('data.id');

        $this->app->make(CompanyContext::class)->forget();

        $this->withToken($key)
            ->postJson("/api/v1/campaigns/{$campaignId}/send")
            ->assertStatus(202);

        $campaign = Campaign::withoutGlobalScopes()->find($campaignId);
        $this->assertSame(2, $campaign->total_recipients);
        $this->assertSame(2, $campaign->sent_count);
        $this->assertSame(0, $campaign->failed_count);

        Http::assertSentCount(2);
        Http::assertSent(function (Request $r) {
            return $r['to'] === '254711000001'
                && $r['type'] === 'template'
                && $r['template']['name'] === 'promo'
                && $r['template']['components'][0]['parameters'][0]['text'] === 'Jane'
                && $r['template']['components'][0]['parameters'][1]['text'] === 'SALE20';
        });

        // Blocked contact is skipped, not messaged.
        $this->assertDatabaseHas('campaign_contact', ['campaign_id' => $campaignId, 'contact_id' => $blocked->id, 'status' => 'cancelled']);

        // Delivery receipts from Meta update the campaign.
        $janeMessage = Message::withoutGlobalScopes()->where('contact_id', $jane->id)->first();
        $this->assertSame('Hi Jane, use code SALE20', $janeMessage->body);

        foreach (['delivered', 'read'] as $status) {
            $event = WebhookEvent::create([
                'company_id' => $this->company->id,
                'event_type' => 'statuses',
                'status' => 'received',
                'payload' => ['statuses' => [['id' => $janeMessage->whatsapp_message_id, 'status' => $status]]],
            ]);
            ProcessWebhookEventJob::dispatchSync($event);
        }

        $campaign->refresh();
        $this->assertSame(1, $campaign->delivered_count);
        $this->assertSame(1, $campaign->read_count);
        $this->assertDatabaseHas('campaign_contact', ['campaign_id' => $campaignId, 'contact_id' => $jane->id, 'status' => 'read']);
    }

    public function test_permanent_meta_errors_fail_the_recipient_without_retrying(): void
    {
        Http::fake([
            '*' => Http::response(['error' => ['message' => 'Recipient phone number not in allowed list', 'code' => 131030]], 400),
        ]);

        $contact = Contact::create(['company_id' => $this->company->id, 'name' => 'Jane', 'phone' => '254711000001']);
        $campaign = Campaign::create([
            'company_id' => $this->company->id, 'name' => 'C', 'message_template_id' => $this->template->id,
            'status' => 'draft', 'template_variables' => ['{{contact.name}}', 'X'],
        ]);
        $campaign->contacts()->attach($contact->id);

        app(SendCampaignService::class)->handle($campaign);

        $campaign->refresh();
        $this->assertSame(1, $campaign->failed_count);
        $this->assertDatabaseHas('campaign_contact', ['contact_id' => $contact->id, 'status' => 'failed']);
        $this->assertStringContainsString('allowed list', Message::withoutGlobalScopes()->first()->error_message);
        Http::assertSentCount(1);
    }

    public function test_campaign_is_rejected_when_variables_do_not_match_template(): void
    {
        $contact = Contact::create(['company_id' => $this->company->id, 'phone' => '254711000001']);
        $campaign = Campaign::create([
            'company_id' => $this->company->id, 'name' => 'C', 'message_template_id' => $this->template->id,
            'status' => 'draft', 'template_variables' => ['only one'],
        ]);
        $campaign->contacts()->attach($contact->id);

        $this->expectExceptionMessage('needs 2 body variable(s)');
        app(SendCampaignService::class)->handle($campaign);
    }

    public function test_scheduled_campaigns_are_sent_when_due(): void
    {
        Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.S1']]])]);

        $contact = Contact::create(['company_id' => $this->company->id, 'name' => 'Jane', 'phone' => '254711000001']);
        $campaign = Campaign::create([
            'company_id' => $this->company->id, 'name' => 'Later', 'message_template_id' => $this->template->id,
            'status' => 'scheduled', 'scheduled_at' => now()->subMinute(), 'template_variables' => ['a', 'b'],
        ]);
        $campaign->contacts()->attach($contact->id);

        $this->artisan('campaigns:dispatch-scheduled')->assertSuccessful();

        $this->assertSame(1, $campaign->fresh()->sent_count);
    }

    public function test_contacts_can_be_imported_from_csv_into_a_list(): void
    {
        $list = ContactList::create(['company_id' => $this->company->id, 'name' => 'Imported', 'is_active' => true]);
        Contact::create(['company_id' => $this->company->id, 'name' => 'Old Name', 'phone' => '254711000001']);

        $path = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($path, "Name,Phone Number,Email\nJane,+254 711 000001,jane@example.test\nJohn,0711000002,\nBad,123,\n");

        $result = app(ContactImportService::class)->import($this->company, $path, $list, '254');

        $this->assertSame(['created' => 1, 'updated' => 1, 'skipped' => 1], array_slice($result, 0, 3));
        $this->assertDatabaseHas('contacts', ['phone' => '254711000002', 'name' => 'John', 'company_id' => $this->company->id]);
        $this->assertDatabaseHas('contacts', ['phone' => '254711000001', 'name' => 'Jane', 'email' => 'jane@example.test']);
        $this->assertSame(2, $list->contacts()->count());
    }

    public function test_the_downloadable_sample_csv_imports_cleanly(): void
    {
        $result = app(ContactImportService::class)->import($this->company, public_path('samples/watnexus-contacts-sample.csv'), null, '254');

        $this->assertSame(['created' => 4, 'updated' => 0, 'skipped' => 0], array_slice($result, 0, 3));
        $this->assertDatabaseHas('contacts', ['phone' => '254701334870', 'name' => 'Grace Mwangi']);
        $this->assertDatabaseHas('contacts', ['phone' => '447700900123', 'name' => 'Oliver Smith']);
    }

    public function test_import_window_shows_the_sample(): void
    {
        // Step 1 of the import dialog is the sample download.
        $html = file_get_contents(resource_path('js/Components/ImportContacts.vue'));

        $this->assertStringContainsString('Download sample CSV', $html);
        $this->assertStringContainsString('samples/watnexus-contacts-sample.csv', $html);
        $this->assertFileExists(public_path('samples/watnexus-contacts-sample.csv'));
    }
}
