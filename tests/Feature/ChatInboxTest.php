<?php

namespace Tests\Feature;

use App\Filament\Pages\Chat;
use App\Jobs\SendWhatsAppMessageJob;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppPhoneNumber;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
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
        Filament::setCurrentPanel('admin');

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

    public function test_page_renders_conversations_with_and_without_names(): void
    {
        $this->conversationFor($this->company, null, '254722000002');

        $this->actingAs($this->user)
            ->get('/admin/chat')
            ->assertOk()
            ->assertSee('Inbox')
            ->assertSee('Jane Wanjiku')
            ->assertSee('+254722000002')
            ->assertSee('Select a conversation');
    }

    public function test_opening_a_conversation_marks_it_read(): void
    {
        Livewire::actingAs($this->user)
            ->test(Chat::class)
            ->call('selectConversation', $this->conversation->id)
            ->assertSee('Hello, is my order ready?')
            ->assertDontSee('Free replies end');

        $this->assertSame(0, $this->conversation->fresh()->unread_count);
        $this->assertNotNull(Message::where('direction', 'inbound')->value('read_at'));
    }

    public function test_reply_inside_the_24_hour_window_is_queued(): void
    {
        Livewire::actingAs($this->user)
            ->test(Chat::class)
            ->call('selectConversation', $this->conversation->id)
            ->set('message', 'Yes, it is ready for pickup!')
            ->call('sendMessage')
            ->assertSet('message', '')
            ->assertSee('Yes, it is ready for pickup!');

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

        Livewire::actingAs($this->user)
            ->test(Chat::class)
            ->call('selectConversation', $old->id)
            ->assertSee('More than 24 hours since their last message')
            ->set('message', 'Hi again')
            ->call('sendMessage');

        $this->assertDatabaseMissing('messages', ['body' => 'Hi again']);
        Queue::assertNothingPushed();
    }

    public function test_template_is_sent_with_personalised_variables(): void
    {
        $template = MessageTemplate::create(['company_id' => $this->company->id, 'name' => 'order_ready', 'category' => 'utility', 'language' => 'en', 'status' => 'approved', 'body' => 'Hi {{1}}, order {{2}} is ready.']);

        Livewire::actingAs($this->user)
            ->test(Chat::class)
            ->call('selectConversation', $this->conversation->id)
            ->set('selectedTemplateId', $template->id)
            ->assertCount('templateVariables', 2)
            ->set('templateVariables', ['{{contact.first_name}}', 'A-1001'])
            ->call('sendTemplate');

        $message = Message::where('type', 'template')->firstOrFail();
        $this->assertSame('Hi Jane, order A-1001 is ready.', $message->body);
        $this->assertSame('Jane', $message->metadata['template_components'][0]['parameters'][0]['text']);
    }

    public function test_missing_template_variables_are_reported(): void
    {
        $template = MessageTemplate::create(['company_id' => $this->company->id, 'name' => 'order_ready', 'category' => 'utility', 'language' => 'en', 'status' => 'approved', 'body' => 'Hi {{1}}, order {{2}} is ready.']);

        Livewire::actingAs($this->user)
            ->test(Chat::class)
            ->call('selectConversation', $this->conversation->id)
            ->set('selectedTemplateId', $template->id)
            ->set('templateVariables', ['Jane', '   '])
            ->call('sendTemplate')
            ->assertNotified('Fill in the template variables');

        $this->assertSame(0, Message::where('type', 'template')->count());
        Queue::assertNothingPushed();
    }

    public function test_search_filters_and_status(): void
    {
        $other = $this->conversationFor($this->company, 'Peter Otieno', '254744000004');

        $page = Livewire::actingAs($this->user)->test(Chat::class);

        $page->set('search', 'Peter')->assertSee('Peter Otieno')->assertDontSee('Jane Wanjiku');
        $page->set('search', '0001')->assertSee('Jane Wanjiku')->assertDontSee('Peter Otieno');
        $page->set('search', '');

        $page->call('selectConversation', $other->id)->call('setStatus', 'closed');
        $this->assertSame('closed', $other->fresh()->status);

        $page->call('closeConversationPanel');
        $page->call('setFilter', 'open')->assertDontSee('Peter Otieno');
        $page->call('setFilter', 'closed')->assertSee('Peter Otieno');
    }

    public function test_cannot_open_another_companys_conversation(): void
    {
        [$otherCompany] = $this->tenant('Other');
        $foreign = $this->conversationFor($otherCompany, 'Secret Customer', '254799000009');

        Livewire::actingAs($this->user)
            ->test(Chat::class)
            ->call('selectConversation', $foreign->id)
            ->assertDontSee('Secret Customer')
            ->assertSee('Select a conversation');
    }

    public function test_new_chat_with_a_local_number_uses_the_company_country_code(): void
    {
        Livewire::actingAs($this->user)
            ->test(Chat::class)
            ->call('openNewChat')
            ->assertSee('Start a conversation')
            ->set('newChatPhone', '0746 990 866')
            ->set('newChatName', 'Brian')
            ->call('startNewChat')
            ->assertHasNoErrors()
            ->assertSet('showNewChat', false)
            ->assertSee('Brian')
            ->assertSee('messaged you yet');

        $contact = Contact::where('phone', '254746990866')->firstOrFail();
        $this->assertSame('Brian', $contact->name);
        $this->assertDatabaseHas('conversations', ['contact_id' => $contact->id, 'company_id' => $this->company->id]);
    }

    public function test_new_chat_rejects_invalid_numbers_and_reuses_existing_conversations(): void
    {
        Livewire::actingAs($this->user)
            ->test(Chat::class)
            ->call('openNewChat')
            ->set('newChatPhone', '12')
            ->call('startNewChat')
            ->assertHasErrors('newChatPhone');

        $before = Conversation::count();

        Livewire::actingAs($this->user)
            ->test(Chat::class)
            ->call('openNewChat')
            ->set('newChatPhone', '+254 711 000 001')
            ->call('startNewChat')
            ->assertSet('selectedConversationId', $this->conversation->id);

        $this->assertSame($before, Conversation::count());
    }

    public function test_waiting_messages_show_a_worker_warning(): void
    {
        $number = WhatsAppPhoneNumber::query()->first();
        $msg = Message::create(['company_id' => $this->company->id, 'conversation_id' => $this->conversation->id, 'whatsapp_phone_number_id' => $number->id, 'contact_id' => $this->conversation->contact_id, 'direction' => 'outbound', 'type' => 'text', 'status' => 'queued', 'body' => 'Waiting']);
        $msg->forceFill(['created_at' => now()->subMinutes(5)])->saveQuietly();

        Livewire::actingAs($this->user)
            ->test(Chat::class)
            ->call('selectConversation', $this->conversation->id)
            ->assertSee('Messages are waiting to be sent');
    }

    public function test_window_notice_only_appears_near_the_end_and_explains_free_ways_to_chat(): void
    {
        Message::query()->where('conversation_id', $this->conversation->id)->update(['created_at' => now()->subHours(22)]);

        Livewire::actingAs($this->user)->test(Chat::class)
            ->call('selectConversation', $this->conversation->id)
            ->assertSee('Free replies end');

        // Closed on a QR-linked number: point to the phone app and the chat link.
        Message::query()->where('conversation_id', $this->conversation->id)->update(['created_at' => now()->subDays(2)]);
        WhatsAppAccount::withoutGlobalScopes()->where('company_id', $this->company->id)->update(['connection_method' => WhatsAppAccount::METHOD_COEXISTENCE]);

        Livewire::actingAs($this->user)->test(Chat::class)
            ->call('selectConversation', $this->conversation->id)
            ->assertSee('reply from the WhatsApp Business app on your phone')
            ->assertSee('chat link &amp; QR code', false);
    }

    public function test_chat_link_and_qr_code_for_a_number(): void
    {
        $number = WhatsAppPhoneNumber::withoutGlobalScopes()->where('company_id', $this->company->id)->first();

        Livewire::actingAs($this->user)
            ->test(\App\Filament\Resources\WhatsAppPhoneNumbers\Pages\ListWhatsAppPhoneNumbers::class)
            ->assertTableActionVisible('chatLink', $number);

        $html = view('filament.admin.chat-link', ['number' => $number, 'company' => 'Acme'])->render();
        $this->assertStringContainsString('https://wa.me/254700000000', $html);
        $this->assertStringContainsString('https://wa.me/254700000000?text=Hi%20Acme', $html);
        $this->assertStringContainsString('data:image/svg+xml;base64,', $html);
        $this->assertStringContainsString('Download QR code', $html);
    }
}
