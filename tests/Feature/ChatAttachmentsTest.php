<?php

namespace Tests\Feature;

use App\Filament\Pages\Chat;
use App\Jobs\ProcessWebhookEventJob;
use App\Jobs\SendWhatsAppMessageJob;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppPhoneNumber;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ChatAttachmentsTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected User $user;

    protected WhatsAppPhoneNumber $number;

    protected Conversation $conversation;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config()->set('services.whatsapp.api_url', 'https://graph.example.test');
        config()->set('services.whatsapp.graph_version', 'v1.0');
        Filament::setCurrentPanel('admin');

        $this->company = Company::create(['name' => 'Acme', 'status' => 'active']);
        $this->user = User::factory()->create(['is_superadmin' => true]);
        $this->user->attachToCompany($this->company, 'admin');
        $this->user->assignRole(Role::findOrCreate('admin', 'web'));

        $account = WhatsAppAccount::create(['company_id' => $this->company->id, 'business_account_id' => 'waba-1', 'name' => 'Acme', 'status' => 'connected', 'access_token' => 'tok']);
        $this->number = WhatsAppPhoneNumber::create(['company_id' => $this->company->id, 'whatsapp_account_id' => $account->id, 'phone_number_id' => 'pn-1', 'phone_number' => '+254 700 000000', 'status' => 'connected', 'is_default' => true]);
    }

    protected function receive(array $inbound): Message
    {
        $event = WebhookEvent::create([
            'company_id' => $this->company->id,
            'event_type' => 'messages',
            'status' => 'received',
            'payload' => [
                'metadata' => ['phone_number_id' => 'pn-1'],
                'contacts' => [['wa_id' => '254711000001', 'profile' => ['name' => 'Jane']]],
                'messages' => [array_merge(['from' => '254711000001', 'id' => 'wamid.'.uniqid()], $inbound)],
            ],
        ]);

        ProcessWebhookEventJob::dispatchSync($event);

        return Message::withoutGlobalScopes()->latest('id')->firstOrFail();
    }

    public function test_incoming_photo_is_downloaded_from_meta_once_and_shown(): void
    {
        Http::fake([
            'https://graph.example.test/v1.0/media-123' => Http::response(['url' => 'https://lookaside.example.test/file/abc', 'mime_type' => 'image/jpeg']),
            'https://lookaside.example.test/*' => Http::response('JPEGDATA', 200, ['Content-Type' => 'image/jpeg']),
        ]);

        $message = $this->receive(['type' => 'image', 'image' => ['id' => 'media-123', 'mime_type' => 'image/jpeg', 'caption' => 'My receipt']]);

        $this->assertSame('My receipt', $message->body);
        $this->assertSame('📷 Photo: My receipt', $message->conversation()->withoutGlobalScopes()->value('last_message'));

        $this->actingAs($this->user)
            ->get(route('messages.media', $message->id))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');

        // Second view is served from storage, not Meta.
        $this->actingAs($this->user)->get(route('messages.media', $message->id))->assertOk();
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Bearer tok'));

        $this->actingAs($this->user)
            ->get('/admin/chat?conversation='.$message->conversation_id)
            ->assertOk()
            ->assertSee(route('messages.media', $message->id), false);
    }

    public function test_incoming_document_keeps_its_filename_and_downloads(): void
    {
        Http::fake([
            'https://graph.example.test/v1.0/doc-1' => Http::response(['url' => 'https://lookaside.example.test/doc', 'mime_type' => 'application/pdf']),
            'https://lookaside.example.test/*' => Http::response('%PDF-1.4', 200),
        ]);

        $message = $this->receive(['type' => 'document', 'document' => ['id' => 'doc-1', 'mime_type' => 'application/pdf', 'filename' => 'invoice-1001.pdf']]);

        $this->assertSame('invoice-1001.pdf', $message->media_filename);

        $this->actingAs($this->user)
            ->get(route('messages.media', $message->id).'?download=1')
            ->assertOk()
            ->assertDownload('invoice-1001.pdf');
    }

    public function test_other_companies_cannot_open_attachments(): void
    {
        Http::fake();
        $message = $this->receive(['type' => 'image', 'image' => ['id' => 'media-9', 'mime_type' => 'image/jpeg']]);

        $other = Company::create(['name' => 'Other', 'status' => 'active']);
        $intruder = User::factory()->create(['is_superadmin' => true]);
        $intruder->attachToCompany($other, 'admin');

        $this->actingAs($intruder)->get(route('messages.media', $message->id))->assertNotFound();
        $this->get(route('messages.media', $message->id));
        Http::assertNothingSent();
    }

    public function test_expired_media_returns_gone(): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => 'Media not found', 'code' => 100]], 404)]);
        $message = $this->receive(['type' => 'image', 'image' => ['id' => 'old-media', 'mime_type' => 'image/jpeg']]);

        $this->actingAs($this->user)->get(route('messages.media', $message->id))->assertStatus(410);
    }

    public function test_agent_can_send_a_photo_with_a_caption(): void
    {
        Http::fake(['https://graph.example.test/v1.0/pn-1/media' => Http::response(['id' => 'uploaded-1'])]);

        // Customer wrote recently, so the 24h window is open.
        $inbound = $this->receive(['type' => 'text', 'text' => ['body' => 'Send me the menu']]);
        Queue::fake();

        Livewire::actingAs($this->user)
            ->test(Chat::class)
            ->call('selectConversation', $inbound->conversation_id)
            ->set('attachment', UploadedFile::fake()->image('menu.jpg', 600, 400))
            ->set('message', "Here's our menu")
            ->call('sendMessage')
            ->assertHasNoErrors()
            ->assertSet('attachment', null);

        $sent = Message::withoutGlobalScopes()->where('direction', 'outbound')->firstOrFail();
        $this->assertSame('image', $sent->type);
        $this->assertSame("Here's our menu", $sent->body);
        $this->assertSame('uploaded-1', $sent->metadata['media_id']);
        Storage::disk('local')->assertExists($sent->metadata['local_media_path']);

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), 'pn-1/media'));
        Queue::assertPushed(SendWhatsAppMessageJob::class);

        // The sender can view what they sent.
        $this->actingAs($this->user)->get(route('messages.media', $sent->id))->assertOk();
    }

    public function test_documents_are_sent_with_their_filename_and_files_are_blocked_outside_the_window(): void
    {
        Http::fake(['*' => Http::response(['id' => 'uploaded-doc'])]);

        $inbound = $this->receive(['type' => 'text', 'text' => ['body' => 'Hi']]);
        Queue::fake();

        Livewire::actingAs($this->user)
            ->test(Chat::class)
            ->call('selectConversation', $inbound->conversation_id)
            ->set('attachment', UploadedFile::fake()->create('quote.pdf', 120, 'application/pdf'))
            ->call('sendMessage');

        $doc = Message::withoutGlobalScopes()->where('type', 'document')->firstOrFail();
        $this->assertSame('quote.pdf', $doc->media_filename);

        // Make the customer's last message older than 24 hours.
        Message::withoutGlobalScopes()->where('direction', 'inbound')->update(['created_at' => now()->subDays(2)]);

        Livewire::actingAs($this->user)
            ->test(Chat::class)
            ->call('selectConversation', $inbound->conversation_id)
            ->set('attachment', UploadedFile::fake()->image('late.jpg'))
            ->call('sendMessage');

        $this->assertSame(1, Message::withoutGlobalScopes()->where('direction', 'outbound')->count());
    }

    public function test_send_job_sends_media_by_id_with_caption_and_filename(): void
    {
        Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.out']]])]);

        $contact = Contact::create(['company_id' => $this->company->id, 'phone' => '254711000001']);
        $conversation = Conversation::create(['company_id' => $this->company->id, 'whatsapp_phone_number_id' => $this->number->id, 'contact_id' => $contact->id, 'status' => 'open']);
        $message = Message::create(['company_id' => $this->company->id, 'conversation_id' => $conversation->id, 'whatsapp_phone_number_id' => $this->number->id, 'contact_id' => $contact->id, 'direction' => 'outbound', 'type' => 'document', 'status' => 'queued', 'body' => 'Your quote', 'media_filename' => 'quote.pdf', 'metadata' => ['media_id' => 'up-1']]);

        SendWhatsAppMessageJob::dispatchSync($message, $this->number);

        Http::assertSent(fn (Request $r) => $r['type'] === 'document'
            && $r['document']['id'] === 'up-1'
            && $r['document']['caption'] === 'Your quote'
            && $r['document']['filename'] === 'quote.pdf');
        $this->assertSame('sent', $message->fresh()->status);
    }

    public function test_caption_box_is_used_and_audio_text_is_sent_separately(): void
    {
        Http::fake(['*' => Http::response(['id' => 'uploaded-x'])]);
        $inbound = $this->receive(['type' => 'text', 'text' => ['body' => 'Hi']]);
        Queue::fake();

        Livewire::actingAs($this->user)
            ->test(Chat::class)
            ->call('selectConversation', $inbound->conversation_id)
            ->set('attachment', UploadedFile::fake()->image('menu.jpg'))
            ->set('attachmentCaption', 'Menu for today')
            ->call('sendMessage')
            ->assertSet('attachmentCaption', '');

        $this->assertSame('Menu for today', Message::withoutGlobalScopes()->where('type', 'image')->value('body'));

        Livewire::actingAs($this->user)
            ->test(Chat::class)
            ->call('selectConversation', $inbound->conversation_id)
            ->set('attachment', UploadedFile::fake()->create('note.mp3', 50, 'audio/mpeg'))
            ->set('attachmentCaption', 'Listen to this')
            ->call('sendMessage');

        $audio = Message::withoutGlobalScopes()->where('type', 'audio')->firstOrFail();
        $this->assertNull($audio->body);
        $this->assertDatabaseHas('messages', ['type' => 'text', 'body' => 'Listen to this', 'direction' => 'outbound']);
    }

    public function test_details_panel_and_opt_out(): void
    {
        Http::fake();
        $inbound = $this->receive(['type' => 'text', 'text' => ['body' => 'Hi']]);

        $page = Livewire::actingAs($this->user)
            ->test(Chat::class)
            ->call('selectConversation', $inbound->conversation_id)
            ->assertSee('Customer details')
            ->assertSee('Opt out (block)');

        $page->call('toggleBlocked');
        $this->assertSame('blocked', Contact::withoutGlobalScopes()->value('status'));

        $page->call('toggleBlocked');
        $this->assertSame('active', Contact::withoutGlobalScopes()->value('status'));
    }
}
