<?php

namespace Tests\Feature;

use App\Jobs\RequestCoexistenceSyncJob;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppPhoneNumber;
use App\Services\WhatsApp\Authentication\SyncWhatsAppPhoneNumbersService;
use App\Services\WhatsApp\Coexistence\CoexistenceSyncService;
use App\Services\WhatsApp\Webhooks\ProcessWhatsAppWebhookService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * WhatsApp Business app numbers connected by QR: chat history, contacts
 * and messages sent from the phone app.
 */
class CoexistenceSyncTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected WhatsAppPhoneNumber $number;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.whatsapp.api_url', 'https://graph.example.test');
        config()->set('services.whatsapp.graph_version', 'v1.0');
        config()->set('services.whatsapp.app_id', 'app-1');
        config()->set('services.whatsapp.app_secret', 'secret-1');

        $this->company = Company::create(['name' => 'Mama Mboga', 'status' => 'active']);
        $account = WhatsAppAccount::create([
            'company_id' => $this->company->id, 'business_account_id' => 'waba-1', 'name' => 'Mama Mboga',
            'status' => 'connected', 'access_token' => 'tok', 'connection_method' => WhatsAppAccount::METHOD_COEXISTENCE,
        ]);
        $this->number = WhatsAppPhoneNumber::create([
            'company_id' => $this->company->id, 'whatsapp_account_id' => $account->id, 'phone_number_id' => 'pn-1',
            'phone_number' => '+254 716 000827', 'status' => 'connected', 'is_default' => true,
        ]);
    }

    protected function webhook(string $field, array $value): void
    {
        app(ProcessWhatsAppWebhookService::class)->handle(['object' => 'whatsapp_business_account', 'entry' => [[
            'id' => 'waba-1',
            'changes' => [['field' => $field, 'value' => ['messaging_product' => 'whatsapp', 'metadata' => [
                'display_phone_number' => '254716000827', 'phone_number_id' => 'pn-1',
            ]] + $value]],
        ]]]);
    }

    public function test_qr_signup_requests_contacts_then_history(): void
    {
        $this->number->forceDelete();
        WhatsAppAccount::withoutGlobalScopes()->delete();
        $user = User::factory()->create(['is_superadmin' => true]);
        $user->attachToCompany($this->company, 'admin');

        Http::fake([
            'https://graph.example.test/v1.0/oauth/access_token*' => Http::response(['access_token' => 'biz-token']),
            'https://graph.example.test/v1.0/waba-9/subscribed_apps' => Http::response(['success' => true]),
            'https://graph.example.test/v1.0/waba-9/phone_numbers*' => Http::response(['data' => [[
                'id' => 'pn-9', 'display_phone_number' => '+254 700 000009', 'status' => 'CONNECTED',
            ]]]),
            'https://graph.example.test/v1.0/waba-9*' => Http::response(['id' => 'waba-9', 'name' => 'Acme WABA']),
            'https://graph.example.test/v1.0/pn-9/smb_app_data' => Http::response(['messaging_product' => 'whatsapp', 'request_id' => 'req-1']),
        ]);

        $this->actingAs($user)->postJson(route('whatsapp.embedded-signup.complete'), [
            'code' => 'code-123', 'waba_id' => 'waba-9', 'phone_number_id' => 'pn-9', 'mode' => 'coexistence',
        ])->assertOk();

        $syncs = collect(Http::recorded())->map(fn ($pair) => $pair[0])
            ->filter(fn (Request $r) => str_ends_with($r->url(), '/pn-9/smb_app_data'))
            ->map(fn (Request $r) => $r['sync_type'])->values()->all();
        $this->assertSame(['smb_app_state_sync', 'history'], $syncs);

        $state = CoexistenceSyncService::state(WhatsAppPhoneNumber::withoutGlobalScopes()->where('phone_number_id', 'pn-9')->first());
        $this->assertSame('requested', $state['history']['status']);
        $this->assertSame('requested', $state['contacts']['status']);
        $this->assertNotNull($state['onboarded_at']);
    }

    public function test_history_is_imported_in_order_with_both_directions(): void
    {
        $this->webhook('history', ['history' => [[
            'metadata' => ['phase' => 1, 'chunk_order' => 2, 'progress' => 60],
            'threads' => [[
                'id' => '254711000001',
                'messages' => [
                    ['from' => '254711000001', 'id' => 'wamid.H1', 'timestamp' => (string) now()->subDays(10)->timestamp, 'type' => 'text', 'text' => ['body' => 'Do you deliver to Kilimani?'], 'history_context' => ['status' => 'READ']],
                    ['from' => '254716000827', 'to' => '254711000001', 'id' => 'wamid.H2', 'timestamp' => (string) now()->subDays(10)->addMinute()->timestamp, 'type' => 'text', 'text' => ['body' => 'Yes, same day!'], 'history_context' => ['status' => 'READ']],
                    ['from' => '254711000001', 'id' => 'wamid.H3', 'timestamp' => (string) now()->subDays(9)->timestamp, 'type' => 'image', 'image' => ['caption' => 'This one', 'mime_type' => 'image/jpeg']],
                ],
            ]],
        ]]]);

        $conversation = Conversation::withoutGlobalScopes()->firstOrFail();
        $messages = Message::withoutGlobalScopes()->orderBy('created_at')->get();

        $this->assertSame(['inbound', 'outbound', 'inbound'], $messages->pluck('direction')->all());
        $this->assertSame(['Do you deliver to Kilimani?', 'Yes, same day!', 'This one'], $messages->pluck('body')->all());
        $this->assertSame('read', $messages[1]->status);
        $this->assertTrue($messages[0]->created_at->isSameDay(now()->subDays(10)));
        $this->assertSame('📷 Photo: This one', $conversation->last_message);
        $this->assertSame(0, $conversation->unread_count);
        $this->assertSame('254711000001', Contact::withoutGlobalScopes()->first()->phone);

        // Replays of the same chunk don't duplicate.
        $this->webhook('history', ['history' => [[
            'metadata' => ['phase' => 2, 'chunk_order' => 1, 'progress' => 100],
            'threads' => [['id' => '254711000001', 'messages' => [
                ['from' => '254711000001', 'id' => 'wamid.H1', 'timestamp' => (string) now()->subDays(10)->timestamp, 'type' => 'text', 'text' => ['body' => 'Do you deliver to Kilimani?']],
            ]]],
        ]]]);
        $this->assertSame(3, Message::withoutGlobalScopes()->count());

        $history = CoexistenceSyncService::state($this->number->fresh())['history'];
        $this->assertSame('completed', $history['status']);
        $this->assertSame(100, $history['progress']);
        $this->assertSame(3, $history['messages']);
    }

    public function test_declined_history_is_recorded(): void
    {
        $this->webhook('history', ['history' => [[
            'errors' => [['code' => 2593109, 'title' => 'History sync is turned off by the business', 'error_data' => ['details' => 'The business declined to share chat history.']]],
        ]]]);

        $history = CoexistenceSyncService::state($this->number->fresh())['history'];
        $this->assertSame('declined', $history['status']);
        $this->assertSame('The business declined to share chat history.', $history['error']);
    }

    public function test_contacts_from_the_app_are_imported_without_overwriting_names(): void
    {
        Contact::create(['company_id' => $this->company->id, 'phone' => '254711000002', 'name' => 'Jane (VIP)', 'status' => 'active']);

        $this->webhook('smb_app_state_sync', ['state_sync' => [
            ['type' => 'contact', 'contact' => ['full_name' => 'John Kamau', 'first_name' => 'John', 'phone_number' => '254711000001'], 'action' => 'add', 'metadata' => ['timestamp' => (string) time()]],
            ['type' => 'contact', 'contact' => ['full_name' => 'Jane W', 'first_name' => 'Jane', 'phone_number' => '+254 711 000002'], 'action' => 'add', 'metadata' => ['timestamp' => (string) time()]],
            ['type' => 'contact', 'contact' => ['phone_number' => '254711000003'], 'action' => 'remove', 'metadata' => ['timestamp' => (string) time()]],
        ]]);

        $this->assertSame('John Kamau', Contact::withoutGlobalScopes()->where('phone', '254711000001')->value('name'));
        $this->assertSame('Jane (VIP)', Contact::withoutGlobalScopes()->where('phone', '254711000002')->value('name'));
        $this->assertSame(2, Contact::withoutGlobalScopes()->count());
        $this->assertSame(2, CoexistenceSyncService::state($this->number->fresh())['contacts']['contacts']);
    }

    public function test_messages_sent_from_the_phone_app_appear_in_the_inbox(): void
    {
        $this->webhook('smb_message_echoes', ['message_echoes' => [[
            'from' => '254716000827', 'to' => '254711000001', 'id' => 'wamid.ECHO1',
            'timestamp' => (string) time(), 'type' => 'text', 'text' => ['body' => 'Your order is on the way 🚚'],
        ]]]);

        $message = Message::withoutGlobalScopes()->firstOrFail();
        $this->assertSame(['outbound', 'sent', 'Your order is on the way 🚚', 'business_app'], [$message->direction, $message->status, $message->body, $message->metadata['source']]);
        $this->assertSame('outbound', Conversation::withoutGlobalScopes()->first()->last_message_direction);

        // It shows in Chat with a "Phone app" label.
        $user = User::factory()->create(['is_superadmin' => true]);
        $user->attachToCompany($this->company, 'admin');
        $user->assignRole(Role::findOrCreate('admin', 'web'));

        $this->actingAs($user)->getJson('/admin/chat/conversations/'.Conversation::withoutGlobalScopes()->first()->id.'/messages')
            ->assertJsonPath('data.items.0.body', 'Your order is on the way 🚚')
            ->assertJsonPath('data.items.0.sent_by.label', 'WhatsApp Business app');
    }

    public function test_import_action_requests_sync_and_explains_failures(): void
    {
        Http::fake([
            'https://graph.example.test/v1.0/pn-1/smb_app_data' => Http::response(['error' => ['message' => 'Sync window has expired']], 400),
        ]);

        try {
            app(CoexistenceSyncService::class)->request($this->number, 'history');
            $this->fail('Expected a failure');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Sync window has expired', $e->getMessage());
        }

        $this->assertSame('failed', CoexistenceSyncService::state($this->number->fresh())['history']['status']);
        $this->assertTrue(CoexistenceSyncService::canRequest($this->number->fresh()));
    }

    public function test_sync_state_survives_a_phone_number_refresh(): void
    {
        $this->number->update(['metadata' => ['coexistence' => ['history' => ['status' => 'completed']]]]);

        Http::fake(['https://graph.example.test/v1.0/waba-1/phone_numbers*' => Http::response(['data' => [[
            'id' => 'pn-1', 'display_phone_number' => '+254 716 000827', 'status' => 'CONNECTED', 'quality_rating' => 'GREEN',
        ]]])]);

        app(SyncWhatsAppPhoneNumbersService::class)->handle($this->number->whatsappAccount()->withoutGlobalScopes()->first());

        $this->assertSame('completed', CoexistenceSyncService::state($this->number->fresh())['history']['status']);
        $this->assertSame('GREEN', $this->number->fresh()->quality_rating);
    }

    public function test_phone_numbers_list_shows_import_status(): void
    {
        $user = User::factory()->create(['is_superadmin' => true]);
        $user->attachToCompany($this->company, 'admin');
        $user->assignRole(Role::findOrCreate('admin', 'web'));
        $this->number->update(['metadata' => ['coexistence' => ['history' => ['status' => 'completed', 'messages' => 1234]]]]);

        $this->actingAs($user)->get('/admin/phone-numbers')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('numbers.0.app_sync', 'Imported 1,234 messages')->where('numbers.0.coexistence', true));
    }

    public function test_refused_sync_after_signup_is_retried_in_the_background(): void
    {
        Queue::fake();
        Http::fake([
            'https://graph.example.test/v1.0/pn-1/smb_app_data' => Http::response(['error' => ['message' => '(#135000) Generic user error', 'code' => 135000]], 400),
        ]);

        $warnings = app(CoexistenceSyncService::class)->startAfterOnboarding($this->number);

        $this->assertCount(1, $warnings);
        $this->assertStringContainsString('keep asking automatically', $warnings[0]);
        Queue::assertPushed(RequestCoexistenceSyncJob::class, fn ($job) => $job->numberId === $this->number->id);
        $this->assertSame('failed', CoexistenceSyncService::state($this->number->fresh())['history']['status']);
    }

    public function test_retry_job_requests_only_what_was_not_accepted(): void
    {
        $this->number->update(['metadata' => ['coexistence' => [
            'onboarded_at' => now()->subMinutes(5)->toIso8601String(),
            'contacts' => ['status' => 'requested'],
            'history' => ['status' => 'failed', 'error' => 'Generic user error'],
        ]]]);
        Http::fake(['https://graph.example.test/v1.0/pn-1/smb_app_data' => Http::response(['request_id' => 'r-1'])]);

        (new RequestCoexistenceSyncJob($this->number->id))->handle(app(CoexistenceSyncService::class));

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request['sync_type'] === 'history');
        $this->assertSame('requested', CoexistenceSyncService::state($this->number->fresh())['history']['status']);
    }

    public function test_retry_job_stops_once_the_24_hour_window_has_passed(): void
    {
        $this->number->update(['metadata' => ['coexistence' => ['onboarded_at' => now()->subHours(25)->toIso8601String()]]]);
        Http::fake();

        (new RequestCoexistenceSyncJob($this->number->id))->handle(app(CoexistenceSyncService::class));

        Http::assertNothingSent();
    }

    protected function admin(): User
    {
        $user = User::factory()->create();
        $user->attachToCompany($this->company, 'admin');
        $user->assignRole(Role::findOrCreate('admin', 'web'));

        return $user;
    }

    public function test_sync_old_chats_button_in_the_inbox_requests_history(): void
    {
        $this->number->update(['metadata' => ['coexistence' => ['onboarded_at' => now()->subHour()->toIso8601String()]]]);
        Http::fake(['https://graph.example.test/v1.0/pn-1/smb_app_data' => Http::response(['request_id' => 'r-1'])]);

        $admin = $this->admin();
        $this->actingAs($admin)->get('/admin/chat')->assertInertia(fn ($page) => $page->where('syncable.0.id', $this->number->id));
        $this->actingAs($admin)->postJson('/admin/chat/sync-old-chats', ['number' => $this->number->id])->assertOk()->assertJsonPath('data.title', 'Syncing old chats');

        Http::assertSentCount(2);
        $this->assertSame('requested', CoexistenceSyncService::state($this->number->fresh())['history']['status']);
    }

    public function test_sync_old_chats_explains_when_the_24_hours_have_passed(): void
    {
        $this->number->update(['metadata' => ['coexistence' => ['onboarded_at' => now()->subDays(3)->toIso8601String()]]]);
        Http::fake();

        $result = app(CoexistenceSyncService::class)->syncOldChats($this->number->fresh());

        $this->assertSame('danger', $result['status']);
        $this->assertStringContainsString('within 24 hours', $result['body']);
        Http::assertNothingSent();
    }

    public function test_sync_old_chats_does_not_ask_twice(): void
    {
        $this->number->update(['metadata' => ['coexistence' => ['onboarded_at' => now()->toIso8601String(), 'history' => ['status' => 'importing']]]]);
        Http::fake();

        $this->assertSame('Sync already under way', app(CoexistenceSyncService::class)->syncOldChats($this->number->fresh())['title']);
        Http::assertNothingSent();
    }

    public function test_sync_old_chats_button_is_hidden_without_business_app_numbers(): void
    {
        WhatsAppAccount::withoutGlobalScopes()->update(['connection_method' => WhatsAppAccount::METHOD_EMBEDDED_SIGNUP]);

        $this->actingAs($this->admin())->get('/admin/chat')->assertInertia(fn ($page) => $page->where('syncable', []));
    }

    public function test_meta_saying_the_window_closed_stops_retries_and_explains_reconnecting(): void
    {
        Queue::fake();
        // Our signup was an hour ago, but Meta counts from the first link and says no.
        $this->number->update(['metadata' => ['coexistence' => ['onboarded_at' => now()->subHour()->toIso8601String()]]]);
        Http::fake(['https://graph.example.test/v1.0/pn-1/smb_app_data' => Http::response(['error' => [
            'message' => '(#135000) Generic user error', 'code' => 135000,
            'error_data' => ['details' => 'Synchronization Request made outside of allowed time window: Synchronization request can only be made within 24 hours of onboarding'],
        ]], 400)]);

        $result = app(CoexistenceSyncService::class)->syncOldChats($this->number->fresh());

        $this->assertSame('Too late to sync this number', $result['title']);
        $this->assertStringContainsString('Business Platform and disconnect', $result['body']);
        $this->assertStringNotContainsString('keep asking', $result['body']);
        Queue::assertNothingPushed();
        $this->assertFalse(CoexistenceSyncService::canRequest($this->number->fresh()));

        // Pressing again doesn't call Meta.
        Http::fake();
        $this->assertSame('Too late to sync this number', app(CoexistenceSyncService::class)->syncOldChats($this->number->fresh())['title']);
        Http::assertNothingSent();
    }

    public function test_linking_the_number_again_reopens_the_window(): void
    {
        $this->number->update(['metadata' => ['coexistence' => ['window_closed_at' => now()->subDay()->toIso8601String()]]]);
        Http::fake(['https://graph.example.test/v1.0/pn-1/smb_app_data' => Http::response(['request_id' => 'r-1'])]);

        $this->assertSame([], app(CoexistenceSyncService::class)->startAfterOnboarding($this->number->fresh()));
        $this->assertTrue(CoexistenceSyncService::canRequest($this->number->fresh()));
        $this->assertSame('requested', CoexistenceSyncService::state($this->number->fresh())['history']['status']);
    }
}
