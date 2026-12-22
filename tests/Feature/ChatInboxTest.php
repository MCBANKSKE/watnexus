<?php

namespace Tests\Feature;

use App\Jobs\SendWhatsAppMessageJob;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppPhoneNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ChatInboxTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Company $company;

    protected Conversation $conversation;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Http::fake();

        [$this->company, $this->user] = $this->tenant('Acme');
        $this->conversation = $this->conversationFor($this->company, 'Jane Wanjiku', '254711000001');
    }

    protected function tenant(string $name): array
    {
        $company = Company::create(['name' => $name, 'status' => 'active']);
        $user = User::factory()->create(['is_superadmin' => true]);
        $user->attachToCompany($company, 'admin');
        $user->assignRole(Role::findOrCreate('admin', 'web'));

        $account = WhatsAppAccount::create(['company_id' => $company->id, 'business_account_id' => 'waba-'.$name, 'name' => $name, 'status' => 'connected', 'access_token' => 'tok']);
        WhatsAppPhoneNumber::create(['company_id' => $company->id, 'whatsapp_account_id' => $account->id, 'phone_number_id' => 'pn-'.$name, 'phone_number' => '+254 700 000000', 'status' => 'connected', 'is_default' => true]);

        return [$company, $user];
    }

    protected function conversationFor(Company $company, ?string $name, string $phone, bool $recentReply = true): Conversation
    {
        $number = WhatsAppPhoneNumber::withoutGlobalScopes()->where('company_id', $company->id)->first();
        $contact = Contact::create(['company_id' => $company->id, 'name' => $name, 'phone' => $phone]);
        $conversation = Conversation::create(['company_id' => $company->id, 'whatsapp_phone_number_id' => $number->id, 'contact_id' => $contact->id, 'status' => 'open', 'unread_count' => 1]);

        $inbound = Message::create(['company_id' => $company->id, 'conversation_id' => $conversation->id, 'whatsapp_phone_number_id' => $number->id, 'contact_id' => $contact->id, 'direction' => 'inbound', 'type' => 'text', 'status' => 'delivered', 'body' => 'Hello, is my order ready?', 'whatsapp_message_id' => 'wamid.in.'.$phone]);

        if (! $recentReply) {
            $inbound->forceFill(['created_at' => now()->subDays(2)])->saveQuietly();
        }

        return $conversation;
    }

    protected function api(): static
    {
        return $this->actingAs($this->user);
    }

    protected function chat(Conversation $c): string
    {
        return "/admin/chat/conversations/{$c->id}";
    }

    public function test_page_renders_conversations_with_and_without_names(): void
    {
        $this->conversationFor($this->company, null, '254722000002');

        $this->api()->get('/admin/chat')->assertOk()->assertInertia(fn ($page) => $page->component('Chat')->has('numbers', 1));

        $this->api()->getJson('/admin/chat/conversations')->assertOk()
            ->assertJsonFragment(['name' => 'Jane Wanjiku'])
            ->assertJsonFragment(['name' => '+254722000002', 'saved_name' => null]);
    }

    public function test_opening_a_conversation_marks_it_read(): void
    {
        $this->api()->getJson($this->chat($this->conversation).'/messages')->assertOk()->assertJsonFragment(['body' => 'Hello, is my order ready?']);
        $this->api()->getJson($this->chat($this->conversation))->assertOk()->assertJsonPath('data.can_reply', true);
        $this->api()->postJson($this->chat($this->conversation).'/read')->assertOk();

        $this->assertSame(0, $this->conversation->fresh()->unread_count);
        $this->assertNotNull(Message::where('direction', 'inbound')->value('read_at'));
    }

    public function test_reply_inside_the_24_hour_window_is_queued(): void
    {
        $this->api()->postJson($this->chat($this->conversation).'/messages', ['body' => 'Yes, it is ready for pickup!'])
            ->assertCreated()->assertJsonPath('data.body', 'Yes, it is ready for pickup!');

        $this->assertDatabaseHas('messages', [
            'conversation_id' => $this->conversation->id,
            'direction' => 'outbound',
            'type' => 'text',
            'body' => 'Yes, it is ready for pickup!',
            'sender_id' => $this->user->id,
        ]);
        Queue::assertPushed(SendWhatsAppMessageJob::class);
    }

    public function test_free_text_is_blocked_when_the_window_is_closed(): void
    {
        $old = $this->conversationFor($this->company, 'Old Customer', '254733000003', recentReply: false);

        $this->api()->getJson($this->chat($old))->assertJsonPath('data.can_reply', false)->assertJsonPath('data.window_closes_at', null);
        $this->api()->postJson($this->chat($old).'/messages', ['body' => 'Hi again'])->assertStatus(422);

        $this->assertDatabaseMissing('messages', ['body' => 'Hi again']);
        Queue::assertNothingPushed();
    }

    public function test_template_is_sent_with_personalised_variables(): void
    {
        $template = MessageTemplate::create(['company_id' => $this->company->id, 'name' => 'order_ready', 'category' => 'utility', 'language' => 'en', 'status' => 'approved', 'body' => 'Hi {{1}}, order {{2}} is ready.']);

        $this->api()->get('/admin/chat')->assertInertia(fn ($page) => $page->where('templates.0.variables', 2));
        $this->api()->postJson($this->chat($this->conversation).'/template', ['template_id' => $template->id, 'variables' => ['{{contact.first_name}}', 'A-1001']])->assertCreated();

        $message = Message::where('type', 'template')->firstOrFail();
        $this->assertSame('Hi Jane, order A-1001 is ready.', $message->body);
        $this->assertSame('Jane', $message->metadata['template_components'][0]['parameters'][0]['text']);
    }

    public function test_missing_template_variables_are_reported(): void
    {
        $template = MessageTemplate::create(['company_id' => $this->company->id, 'name' => 'order_ready', 'category' => 'utility', 'language' => 'en', 'status' => 'approved', 'body' => 'Hi {{1}}, order {{2}} is ready.']);

        $this->api()->postJson($this->chat($this->conversation).'/template', ['template_id' => $template->id, 'variables' => ['Jane', '   ']])
            ->assertStatus(422)->assertJsonPath('message', 'This template needs 2 value(s).');

        $this->assertSame(0, Message::where('type', 'template')->count());
        Queue::assertNothingPushed();
    }

    public function test_search_filters_and_status(): void
    {
        $other = $this->conversationFor($this->company, 'Peter Otieno', '254744000004');

        $this->api()->getJson('/admin/chat/conversations?search=Peter')->assertJsonFragment(['name' => 'Peter Otieno'])->assertJsonMissing(['name' => 'Jane Wanjiku']);
        $this->api()->getJson('/admin/chat/conversations?search=0001')->assertJsonFragment(['name' => 'Jane Wanjiku'])->assertJsonMissing(['name' => 'Peter Otieno']);

        $this->api()->patchJson($this->chat($other), ['status' => 'closed'])->assertOk();
        $this->assertSame('closed', $other->fresh()->status);

        $this->api()->getJson('/admin/chat/conversations?filter=open')->assertJsonMissing(['name' => 'Peter Otieno']);
        $this->api()->getJson('/admin/chat/conversations?filter=closed')->assertJsonFragment(['name' => 'Peter Otieno']);
    }

    public function test_cannot_open_another_companys_conversation(): void
    {
        [$otherCompany] = $this->tenant('Other');
        $foreign = $this->conversationFor($otherCompany, 'Secret Customer', '254799000009');

        $this->api()->getJson($this->chat($foreign))->assertNotFound();
        $this->api()->getJson($this->chat($foreign).'/messages')->assertNotFound();
        $this->api()->postJson($this->chat($foreign).'/messages', ['body' => 'hi'])->assertNotFound();
        $this->api()->getJson('/admin/chat/conversations')->assertJsonMissing(['name' => 'Secret Customer']);
    }

    public function test_new_chat_with_a_local_number_uses_the_company_country_code(): void
    {
        $this->api()->postJson('/admin/chat/conversations', ['phone' => '0746 990 866', 'name' => 'Brian'])->assertOk()
            ->assertJsonPath('data.contact.name', 'Brian');

        $contact = Contact::where('phone', '254746990866')->firstOrFail();
        $this->assertSame('Brian', $contact->name);
        $this->assertDatabaseHas('conversations', ['contact_id' => $contact->id, 'company_id' => $this->company->id]);
    }

    public function test_new_chat_rejects_invalid_numbers_and_reuses_existing_conversations(): void
    {
        $this->api()->postJson('/admin/chat/conversations', ['phone' => '12'])->assertStatus(422);

        $before = Conversation::count();
        $this->api()->postJson('/admin/chat/conversations', ['phone' => '+254 711 000 001'])->assertOk()->assertJsonPath('data.id', $this->conversation->id);
        $this->assertSame($before, Conversation::count());
    }

    public function test_window_state_for_the_reply_notice(): void
    {
        Message::query()->where('conversation_id', $this->conversation->id)->update(['created_at' => now()->subHours(22)]);
        $closes = $this->api()->getJson($this->chat($this->conversation))->assertJsonPath('data.can_reply', true)->json('data.window_closes_at');
        $this->assertTrue(now()->addHours(3)->gt($closes));

        // Closed on a QR-linked number: the page points to the phone app.
        Message::query()->where('conversation_id', $this->conversation->id)->update(['created_at' => now()->subDays(2)]);
        WhatsAppAccount::withoutGlobalScopes()->where('company_id', $this->company->id)->update(['connection_method' => WhatsAppAccount::METHOD_COEXISTENCE]);

        $this->api()->getJson($this->chat($this->conversation))->assertJsonPath('data.can_reply', false)->assertJsonPath('data.on_business_app', true);
    }

    public function test_chat_link_and_qr_code_for_a_number(): void
    {
        $number = WhatsAppPhoneNumber::withoutGlobalScopes()->where('company_id', $this->company->id)->first();

        $this->api()->getJson("/admin/phone-numbers/{$number->id}/chat-link")->assertOk()
            ->assertJsonPath('data.plain', 'https://wa.me/254700000000')
            ->assertJsonPath('data.with_text', fn ($url) => str_starts_with($url, 'https://wa.me/254700000000?text=Hi%20Acme'))
            ->assertJsonPath('data.qr', fn ($qr) => str_starts_with($qr, 'data:image/svg+xml;base64,'));
    }
}
