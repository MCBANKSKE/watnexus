<?php

namespace Tests\Feature;

use App\Filament\Pages\Chat;
use App\Jobs\SendWhatsAppMessageJob;
use App\Models\Campaign;
use App\Models\Company;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppPhoneNumber;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class MobileApiTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected User $admin;

    protected WhatsAppPhoneNumber $sales;

    protected WhatsAppPhoneNumber $support;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        // WhatsApp media uploads answer with an id; everything else is empty.
        Http::fake(['*/media' => Http::response(['id' => 'uploaded-1']), '*' => Http::response()]);

        $this->company = Company::create(['name' => 'Acme', 'status' => 'active']);
        $this->admin = User::factory()->create(['email' => 'owner@acme.test', 'password' => bcrypt('secret-pass')]);
        $this->admin->attachToCompany($this->company, 'admin');

        $account = WhatsAppAccount::create(['company_id' => $this->company->id, 'business_account_id' => 'waba-acme', 'name' => 'Acme', 'status' => 'connected', 'access_token' => 'tok']);
        $this->sales = WhatsAppPhoneNumber::create(['company_id' => $this->company->id, 'whatsapp_account_id' => $account->id, 'phone_number_id' => 'pn-sales', 'phone_number' => '+254 700 000001', 'display_name' => 'Sales', 'status' => 'connected', 'is_default' => true]);
        $this->support = WhatsAppPhoneNumber::create(['company_id' => $this->company->id, 'whatsapp_account_id' => $account->id, 'phone_number_id' => 'pn-support', 'phone_number' => '+254 700 000002', 'display_name' => 'Support', 'status' => 'connected']);
    }

    protected function chat(WhatsAppPhoneNumber $number, string $name, string $phone, bool $recent = true, ?Company $company = null): Conversation
    {
        $companyId = $company?->id ?? $this->company->id;
        $contact = Contact::withoutGlobalScopes()->create(['company_id' => $companyId, 'name' => $name, 'phone' => $phone]);
        $conversation = Conversation::withoutGlobalScopes()->create(['company_id' => $companyId, 'whatsapp_phone_number_id' => $number->id, 'contact_id' => $contact->id, 'status' => 'open', 'unread_count' => 1, 'last_message' => 'Hi from '.$name, 'last_message_at' => now()]);
        $inbound = Message::withoutGlobalScopes()->create(['company_id' => $companyId, 'conversation_id' => $conversation->id, 'whatsapp_phone_number_id' => $number->id, 'contact_id' => $contact->id, 'direction' => 'inbound', 'type' => 'text', 'status' => 'delivered', 'body' => 'Hi from '.$name, 'whatsapp_message_id' => 'wamid.'.$phone]);

        if (! $recent) {
            $inbound->forceFill(['created_at' => now()->subDays(2)])->saveQuietly();
        }

        return $conversation;
    }

    protected function token(?User $user = null): array
    {
        $this->app['auth']->forgetGuards();
        $token = ($user ?? $this->admin)->createToken('test', ['mobile'])->plainTextToken;

        return ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'];
    }

    public function test_sign_in_with_dashboard_email_and_password(): void
    {
        $this->postJson('/api/mobile/v1/auth/login', ['email' => 'owner@acme.test', 'password' => 'wrong'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Wrong email or password.');

        $response = $this->postJson('/api/mobile/v1/auth/login', ['email' => 'owner@acme.test', 'password' => 'secret-pass', 'device_name' => 'Pixel 9'])
            ->assertOk()
            ->assertJsonPath('data.user.role', 'admin')
            ->assertJsonPath('data.user.can_manage', true)
            ->assertJsonPath('data.company.name', 'Acme');

        $token = $response->json('data.token');
        $this->assertNotEmpty($token);

        $this->getJson('/api/mobile/v1/me', ['Authorization' => 'Bearer '.$token])
            ->assertOk()
            ->assertJsonPath('data.user.email', 'owner@acme.test');

        $this->postJson('/api/mobile/v1/auth/logout', [], ['Authorization' => 'Bearer '.$token])->assertOk();
        $this->assertSame(0, $this->admin->tokens()->count());
    }

    public function test_users_whose_access_was_turned_off_cannot_sign_in(): void
    {
        $agent = User::factory()->create(['email' => 'agent@acme.test', 'password' => bcrypt('secret-pass')]);
        $agent->attachToCompany($this->company, 'member');
        $this->company->users()->updateExistingPivot($agent->id, ['is_active' => false]);

        $this->postJson('/api/mobile/v1/auth/login', ['email' => 'agent@acme.test', 'password' => 'secret-pass'])
            ->assertStatus(403)
            ->assertJsonPath('message', 'Your access has been turned off. Ask your company admin to turn it back on.');
    }

    public function test_chats_from_all_numbers_or_filtered_by_one_number(): void
    {
        $this->chat($this->sales, 'Jane', '254711000001');
        $this->chat($this->support, 'Otieno', '254711000002');
        $this->chat($this->support, 'Amina', '254711000003');

        $headers = $this->token();

        $this->getJson('/api/mobile/v1/numbers', $headers)
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.label', 'Sales')
            ->assertJsonPath('data.1.unread_chats', 2);

        $this->getJson('/api/mobile/v1/conversations', $headers)
            ->assertOk()
            ->assertJsonPath('data.total', 3)
            ->assertJsonPath('data.counts.unread', 3);

        $support = $this->getJson('/api/mobile/v1/conversations?number='.$this->support->id, $headers)
            ->assertOk()
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.counts.all', 2);

        $this->assertEqualsCanonicalizing(['Otieno', 'Amina'], collect($support->json('data.items'))->pluck('contact.name')->all());
        $this->assertSame('Support', $support->json('data.items.0.number.label'));

        $this->getJson('/api/mobile/v1/conversations?search=jane', $headers)
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.items.0.contact.name', 'Jane');
    }

    public function test_reply_from_the_app_is_sent_on_the_chats_number_and_credited_to_the_user(): void
    {
        $conversation = $this->chat($this->support, 'Otieno', '254711000002');
        $headers = $this->token();

        $this->getJson("/api/mobile/v1/conversations/{$conversation->id}", $headers)
            ->assertOk()
            ->assertJsonPath('data.can_reply', true);

        $this->getJson("/api/mobile/v1/conversations/{$conversation->id}/messages", $headers)
            ->assertOk()
            ->assertJsonPath('data.items.0.body', 'Hi from Otieno')
            ->assertJsonPath('data.has_more', false);

        $this->postJson("/api/mobile/v1/conversations/{$conversation->id}/read", [], $headers)->assertOk();
        $this->assertSame(0, $conversation->fresh()->unread_count);

        $this->postJson("/api/mobile/v1/conversations/{$conversation->id}/messages", ['body' => 'On it!'], $headers)
            ->assertCreated()
            ->assertJsonPath('data.sent_by.type', 'user')
            ->assertJsonPath('data.sent_by.user_name', $this->admin->name);

        $this->assertDatabaseHas('messages', ['body' => 'On it!', 'whatsapp_phone_number_id' => $this->support->id, 'sender_id' => $this->admin->id, 'direction' => 'outbound']);
        Queue::assertPushed(SendWhatsAppMessageJob::class);
    }

    public function test_closed_window_needs_a_template(): void
    {
        $conversation = $this->chat($this->sales, 'Old', '254711000009', recent: false);
        $template = MessageTemplate::create(['company_id' => $this->company->id, 'name' => 'follow_up', 'category' => 'utility', 'language' => 'en', 'status' => 'approved', 'body' => 'Hi {{1}}, any questions?']);
        $headers = $this->token();

        $this->getJson("/api/mobile/v1/conversations/{$conversation->id}", $headers)->assertJsonPath('data.can_reply', false);

        $this->postJson("/api/mobile/v1/conversations/{$conversation->id}/messages", ['body' => 'Hello?'], $headers)
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->getJson('/api/mobile/v1/templates', $headers)->assertJsonPath('data.0.variables', 1);

        $this->postJson("/api/mobile/v1/conversations/{$conversation->id}/template", ['template_id' => $template->id, 'variables' => []], $headers)
            ->assertStatus(422)
            ->assertJsonPath('message', 'This template needs 1 value(s).');

        $this->postJson("/api/mobile/v1/conversations/{$conversation->id}/template", ['template_id' => $template->id, 'variables' => ['{{contact.first_name}}']], $headers)
            ->assertCreated()
            ->assertJsonPath('data.body', 'Hi Old, any questions?');
    }

    public function test_other_companies_data_is_not_found(): void
    {
        $other = Company::create(['name' => 'Other', 'status' => 'active']);
        $otherAccount = WhatsAppAccount::withoutGlobalScopes()->create(['company_id' => $other->id, 'business_account_id' => 'waba-other', 'name' => 'Other', 'status' => 'connected', 'access_token' => 'tok']);
        $otherNumber = WhatsAppPhoneNumber::withoutGlobalScopes()->create(['company_id' => $other->id, 'whatsapp_account_id' => $otherAccount->id, 'phone_number_id' => 'pn-other', 'phone_number' => '+254 799 000000', 'status' => 'connected']);
        $theirs = $this->chat($otherNumber, 'Secret', '254799000001', company: $other);
        $headers = $this->token();

        $this->getJson("/api/mobile/v1/conversations/{$theirs->id}", $headers)->assertNotFound();
        $this->postJson("/api/mobile/v1/conversations/{$theirs->id}/messages", ['body' => 'x'], $headers)->assertNotFound();
        $this->getJson("/api/mobile/v1/contacts/{$theirs->contact_id}", $headers)->assertNotFound();
        $this->getJson('/api/mobile/v1/conversations', $headers)->assertJsonPath('data.total', 0);
        $this->getJson('/api/mobile/v1/me', $headers + ['X-Company-Id' => (string) $other->id])->assertForbidden();
    }

    public function test_contacts_can_be_searched_saved_and_messaged(): void
    {
        $headers = $this->token();

        $contact = $this->postJson('/api/mobile/v1/contacts', ['phone' => '0712 345 678', 'name' => 'Brian'], $headers)
            ->assertCreated()
            ->assertJsonPath('data.phone', '+254712345678')
            ->json('data');

        $this->getJson('/api/mobile/v1/contacts?search=bri', $headers)
            ->assertOk()
            ->assertJsonPath('data.total', 1);

        $chat = $this->postJson('/api/mobile/v1/conversations', ['contact_id' => $contact['id'], 'number_id' => $this->support->id], $headers)
            ->assertOk()
            ->assertJsonPath('data.number.label', 'Support')
            ->json('data');

        $this->getJson("/api/mobile/v1/contacts/{$contact['id']}", $headers)
            ->assertOk()
            ->assertJsonPath('data.conversations.0.id', $chat['id']);

        $this->patchJson("/api/mobile/v1/contacts/{$contact['id']}", ['blocked' => true], $headers)
            ->assertOk()
            ->assertJsonPath('data.blocked', true);
    }

    public function test_campaigns_for_admins_only(): void
    {
        $template = MessageTemplate::create(['company_id' => $this->company->id, 'name' => 'promo', 'category' => 'marketing', 'language' => 'en', 'status' => 'approved', 'body' => 'Big sale today!']);
        $list = ContactList::create(['company_id' => $this->company->id, 'name' => 'VIP', 'is_active' => true]);
        $list->contacts()->attach(Contact::create(['company_id' => $this->company->id, 'name' => 'Jane', 'phone' => '254711000001']));

        $agent = User::factory()->create();
        $agent->attachToCompany($this->company, 'member');
        $this->getJson('/api/mobile/v1/campaigns', $this->token($agent))->assertForbidden();
        $this->getJson('/api/mobile/v1/me', $this->token($agent))->assertJsonPath('data.user.can_manage', false);

        $headers = $this->token();

        $this->getJson('/api/mobile/v1/campaign-lists', $headers)
            ->assertOk()
            ->assertJsonPath('data.0.contacts', 1);

        $this->postJson('/api/mobile/v1/campaigns', ['name' => 'Sale', 'message_template_id' => $template->id], $headers)
            ->assertStatus(422);

        $campaign = $this->postJson('/api/mobile/v1/campaigns', [
            'name' => 'Sale',
            'message_template_id' => $template->id,
            'phone_number_id' => $this->sales->id,
            'contact_list_ids' => [$list->id],
            'send_now' => true,
        ], $headers)
            ->assertStatus(202)
            ->assertJsonPath('data.can_send', false)
            ->json('data');

        $this->assertSame($this->admin->id, Campaign::withoutGlobalScopes()->find($campaign['id'])->created_by);

        $this->getJson('/api/mobile/v1/campaigns', $headers)
            ->assertOk()
            ->assertJsonPath('data.items.0.name', 'Sale');

        $this->getJson("/api/mobile/v1/campaigns/{$campaign['id']}", $headers)
            ->assertOk()
            ->assertJsonPath('data.template_body', 'Big sale today!');
    }

    public function test_photos_documents_and_voice_notes_can_be_sent_and_opened(): void
    {
        Storage::fake('local');
        config()->set('services.whatsapp.api_url', 'https://graph.example.test');
        config()->set('services.whatsapp.graph_version', 'v1.0');

        $conversation = $this->chat($this->support, 'Otieno', '254711000002');
        $headers = $this->token();

        $photo = $this->post("/api/mobile/v1/conversations/{$conversation->id}/media", [
            'file' => UploadedFile::fake()->image('menu.jpg', 600, 400),
            'caption' => 'Our menu',
        ], $headers)
            ->assertCreated()
            ->assertJsonPath('data.0.type', 'image')
            ->assertJsonPath('data.0.body', 'Our menu')
            ->assertJsonPath('data.0.has_media', true)
            ->assertJsonPath('data.0.mime_type', 'image/jpeg')
            ->json('data.0');

        $this->assertDatabaseHas('messages', ['id' => $photo['id'], 'whatsapp_phone_number_id' => $this->support->id, 'sender_id' => $this->admin->id]);

        // The signed link opens without a token; a tampered one does not.
        $this->get($photo['media_url'])->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get(str_replace('signature=', 'signature=x', $photo['media_url']))->assertForbidden();
        $this->get("/api/mobile/v1/media/{$photo['id']}")->assertForbidden();

        // Voice notes can't have captions: the text is sent on its own.
        $voice = $this->post("/api/mobile/v1/conversations/{$conversation->id}/media", [
            'file' => UploadedFile::fake()->create('note.ogg', 40, 'audio/ogg'),
            'caption' => 'Listen to this',
        ], $headers)->assertCreated()->json('data');

        $this->assertSame(['audio', 'text'], array_column($voice, 'type'));

        // History shows the media with a link.
        $items = $this->getJson("/api/mobile/v1/conversations/{$conversation->id}/messages", $headers)->json('data.items');
        $this->assertNotNull(collect($items)->firstWhere('type', 'image')['media_url']);

        // Outside the 24-hour window files are refused.
        Message::withoutGlobalScopes()->where('direction', 'inbound')->update(['created_at' => now()->subDays(2)]);
        $this->post("/api/mobile/v1/conversations/{$conversation->id}/media", ['file' => UploadedFile::fake()->image('late.jpg')], $headers)
            ->assertStatus(422);
    }

    public function test_web_inbox_can_filter_by_number(): void
    {
        Filament::setCurrentPanel('admin');
        $this->chat($this->sales, 'Jane', '254711000001');
        $this->chat($this->support, 'Otieno', '254711000002');

        Livewire::actingAs($this->admin)
            ->test(Chat::class)
            ->set('filter', 'all')
            ->assertSee('All numbers')
            ->assertSee('Jane')
            ->assertSee('Otieno')
            ->call('setNumber', $this->support->id)
            ->assertSet('numberId', $this->support->id)
            ->assertSee('Otieno')
            ->assertDontSee('Jane')
            ->call('setNumber', null)
            ->assertSee('Jane');
    }

    public function test_phone_contacts_sync_adds_new_numbers_without_overwriting_names(): void
    {
        \App\Models\Contact::create(['company_id' => $this->company->id, 'name' => 'Amina (VIP)', 'phone' => '254712345678', 'status' => 'active']);
        \App\Models\Contact::create(['company_id' => $this->company->id, 'name' => null, 'phone' => '254733912450', 'status' => 'active']);

        $this->postJson('/api/mobile/v1/contacts/sync', ['country' => 'KE', 'contacts' => [
            ['name' => 'Amina Wanjiru', 'phone' => '0712 345 678'],
            ['name' => 'Brian Otieno', 'phone' => '+254 733 912 450'],
            ['name' => 'Grace Mwangi', 'phone' => '0701334870'],
            ['name' => 'Grace (work)', 'phone' => '+254701334870'],
            ['name' => 'Oliver', 'phone' => '+44 7700 900123'],
            ['name' => 'Short code', 'phone' => '100'],
        ]], $this->token())
            ->assertOk()
            ->assertJsonPath('data.created', 2)
            ->assertJsonPath('data.updated', 1)
            ->assertJsonPath('data.unchanged', 1)
            ->assertJsonPath('data.invalid', 1);

        $this->assertDatabaseHas('contacts', ['company_id' => $this->company->id, 'phone' => '254712345678', 'name' => 'Amina (VIP)']);
        $this->assertDatabaseHas('contacts', ['company_id' => $this->company->id, 'phone' => '254733912450', 'name' => 'Brian Otieno']);
        $this->assertDatabaseHas('contacts', ['company_id' => $this->company->id, 'phone' => '254701334870', 'name' => 'Grace Mwangi']);
        $this->assertDatabaseHas('contacts', ['company_id' => $this->company->id, 'phone' => '447700900123']);
    }

    public function test_phone_contacts_sync_respects_the_plan_contact_limit(): void
    {
        $this->partialMock(\App\Services\Billing\BillingService::class, fn ($mock) => $mock->shouldReceive('usage')->andReturn([
            'contacts' => ['label' => 'Contacts', 'used' => 9, 'limit' => 10],
        ]));

        $this->postJson('/api/mobile/v1/contacts/sync', ['country' => 'KE', 'contacts' => [
            ['name' => 'One', 'phone' => '0711000001'],
            ['name' => 'Two', 'phone' => '0711000002'],
        ]], $this->token())
            ->assertOk()
            ->assertJsonPath('data.created', 1)
            ->assertJsonPath('data.over_limit', 1)
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'contact limit'));
    }

    public function test_phone_contacts_sync_rejects_oversized_batches(): void
    {
        $contacts = array_fill(0, 501, ['name' => 'X', 'phone' => '0711000001']);

        $this->postJson('/api/mobile/v1/contacts/sync', ['contacts' => $contacts], $this->token())->assertStatus(422);
    }
}
