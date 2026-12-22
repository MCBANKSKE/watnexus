<?php

namespace Tests\Feature;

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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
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
            ->getJson("/admin/chat/conversations/{$message->conversation_id}/messages")
            ->assertOk()
            ->assertJsonPath('data.items.0.media_url', fn ($url) => str_contains($url, '/'.$message->id));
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

    protected function sendFile(Message $inbound, UploadedFile $file, ?string $caption = null)
    {
        return $this->actingAs($this->user)->post("/admin/chat/conversations/{$inbound->conversation_id}/media", array_filter(['file' => $file, 'caption' => $caption]), ['Accept' => 'application/json']);
    }

    public function test_agent_can_send_a_photo_with_a_caption(): void
    {
        Http::fake(['https://graph.example.test/v1.0/pn-1/media' => Http::response(['id' => 'uploaded-1'])]);

        // Customer wrote recently, so the 24h window is open.
        $inbound = $this->receive(['type' => 'text', 'text' => ['body' => 'Send me the menu']]);
        Queue::fake();

        $this->actingAs($this->user)->post("/admin/chat/conversations/{$inbound->conversation_id}/media", ['file' => UploadedFile::fake()->image('menu.jpg', 600, 400), 'caption' => "Here's our menu"], ['Accept' => 'application/json'])
            ->assertCreated();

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

        $this->sendFile($inbound, UploadedFile::fake()->create('quote.pdf', 120, 'application/pdf'))->assertCreated();

        $doc = Message::withoutGlobalScopes()->where('type', 'document')->firstOrFail();
        $this->assertSame('quote.pdf', $doc->media_filename);

        // Make the customer's last message older than 24 hours.
        Message::withoutGlobalScopes()->where('direction', 'inbound')->update(['created_at' => now()->subDays(2)]);

        $this->sendFile($inbound, UploadedFile::fake()->image('late.jpg'))->assertStatus(422);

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

        $this->sendFile($inbound, UploadedFile::fake()->image('menu.jpg'), 'Menu for today')->assertCreated();

        $this->assertSame('Menu for today', Message::withoutGlobalScopes()->where('type', 'image')->value('body'));

        $this->sendFile($inbound, UploadedFile::fake()->create('note.mp3', 50, 'audio/mpeg'), 'Listen to this')->assertCreated();

        $audio = Message::withoutGlobalScopes()->where('type', 'audio')->firstOrFail();
        $this->assertNull($audio->body);
        $this->assertDatabaseHas('messages', ['type' => 'text', 'body' => 'Listen to this', 'direction' => 'outbound']);
    }

    public function test_details_panel_and_opt_out(): void
    {
        Http::fake();
        $inbound = $this->receive(['type' => 'text', 'text' => ['body' => 'Hi']]);

        $chat = "/admin/chat/conversations/{$inbound->conversation_id}";
        $this->actingAs($this->user)->getJson("{$chat}/details")->assertOk()->assertJsonPath('data.received', 1)->assertJsonPath('data.contact.blocked', false);

        $this->actingAs($this->user)->postJson("{$chat}/block")->assertOk();
        $this->assertSame('blocked', Contact::withoutGlobalScopes()->value('status'));

        $this->actingAs($this->user)->postJson("{$chat}/block")->assertOk();
        $this->assertSame('active', Contact::withoutGlobalScopes()->value('status'));
    }
}
