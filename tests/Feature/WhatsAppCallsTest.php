<?php

namespace Tests\Feature;

use App\Jobs\ProcessWebhookEventJob;
use App\Models\Call;
use App\Models\Company;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppPhoneNumber;
use App\Services\Messaging\MessageStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppCallsTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected User $agent;

    protected WhatsAppPhoneNumber $number;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('services.whatsapp.api_url', 'https://graph.example.test');

        $this->company = Company::create(['name' => 'Acme', 'status' => 'active']);
        $this->agent = User::factory()->create();
        $this->agent->attachToCompany($this->company, 'agent');
        $account = WhatsAppAccount::create(['company_id' => $this->company->id, 'business_account_id' => 'waba-1', 'name' => 'Acme', 'status' => 'connected', 'access_token' => 'tok']);
        $this->number = WhatsAppPhoneNumber::create(['company_id' => $this->company->id, 'whatsapp_account_id' => $account->id, 'phone_number_id' => 'pn-1', 'phone_number' => '+254700000001', 'display_name' => 'Acme', 'status' => 'connected', 'metadata' => ['calling_enabled' => true]]);
    }

    protected function webhook(array $calls, array $extra = []): void
    {
        $event = WebhookEvent::create([
            'event_type' => 'calls', 'status' => 'received', 'attempts' => 0,
            'payload' => array_merge(['metadata' => ['phone_number_id' => 'pn-1'], 'contacts' => [['wa_id' => '254711222333', 'profile' => ['name' => 'Jane']]], 'calls' => $calls], $extra),
        ]);
        (new ProcessWebhookEventJob($event))->handle(app(MessageStatusService::class));
    }

    public function test_a_customer_call_rings_and_can_be_answered_from_the_browser(): void
    {
        Http::fake(['*/pn-1/calls' => Http::response(['success' => true])]);

        $this->webhook([['id' => 'wacid.1', 'from' => '254711222333', 'to' => '254700000001', 'event' => 'connect', 'timestamp' => (string) time(), 'session' => ['sdp_type' => 'offer', 'sdp' => 'v=0 offer']]]);

        $call = Call::withoutGlobalScopes()->firstOrFail();
        $this->assertSame('ringing', $call->status);
        $this->assertSame('inbound', $call->direction);
        $this->assertNotNull($call->conversation_id);

        $this->actingAs($this->agent)->getJson('/admin/calls/active')->assertOk()->assertJsonPath('data.0.id', $call->id);
        $this->actingAs($this->agent)->getJson("/admin/calls/{$call->id}/offer")->assertOk()->assertJsonPath('data.sdp', 'v=0 offer');
        $this->actingAs($this->agent)->postJson("/admin/calls/{$call->id}/accept", ['sdp' => 'v=0 answer'])->assertOk()->assertJsonPath('data.status', 'answered');

        Http::assertSent(fn ($r) => $r['action'] === 'pre_accept' && $r['session']['sdp'] === 'v=0 answer' && $r['call_id'] === 'wacid.1');
        Http::assertSent(fn ($r) => $r['action'] === 'accept');

        // A second agent is too late.
        $other = User::factory()->create();
        $other->attachToCompany($this->company, 'agent');
        $this->actingAs($other)->postJson("/admin/calls/{$call->id}/accept", ['sdp' => 'v=0'])->assertStatus(409);

        $this->webhook([['id' => 'wacid.1', 'event' => 'terminate', 'status' => 'Completed', 'duration' => 95]]);
        $this->assertSame('ended', $call->fresh()->status);
        $this->assertSame(95, $call->fresh()->duration);
    }

    public function test_an_unanswered_call_is_missed(): void
    {
        $this->webhook([['id' => 'wacid.2', 'from' => '254711222333', 'event' => 'connect', 'session' => ['sdp_type' => 'offer', 'sdp' => 'v=0']]]);
        $this->webhook([['id' => 'wacid.2', 'event' => 'terminate', 'status' => 'Failed']]);

        $this->assertSame('missed', Call::withoutGlobalScopes()->first()->status);
    }

    public function test_calling_a_customer_sends_the_offer_and_takes_metas_answer(): void
    {
        Http::fake(['*/pn-1/calls' => Http::response(['calls' => [['id' => 'wacid.out']]])]);
        $this->webhook([['id' => 'wacid.seed', 'from' => '254711222333', 'event' => 'connect', 'session' => ['sdp_type' => 'offer', 'sdp' => 'x']]]);
        $conversation = Call::withoutGlobalScopes()->first()->conversation_id;

        $this->actingAs($this->agent)->postJson("/admin/calls/start/{$conversation}", ['sdp' => 'v=0 my offer'])->assertCreated();
        Http::assertSent(fn ($r) => $r['action'] === 'connect' && $r['to'] === '254711222333');

        $call = Call::withoutGlobalScopes()->where('wa_call_id', 'wacid.out')->firstOrFail();
        $this->webhook([['id' => 'wacid.out', 'event' => 'connect', 'session' => ['sdp_type' => 'answer', 'sdp' => 'v=0 meta answer']]]);
        $this->actingAs($this->agent)->getJson("/admin/calls/{$call->id}/answer")->assertJsonPath('data.sdp', 'v=0 meta answer');

        (new ProcessWebhookEventJob(WebhookEvent::create(['event_type' => 'messages', 'status' => 'received', 'attempts' => 0, 'payload' => ['metadata' => ['phone_number_id' => 'pn-1'], 'statuses' => [['id' => 'wacid.out', 'type' => 'call', 'status' => 'ACCEPTED']]]])))
            ->handle(app(MessageStatusService::class));
        $this->assertSame('answered', $call->fresh()->status);
    }

    public function test_calls_of_another_company_are_hidden(): void
    {
        $this->webhook([['id' => 'wacid.3', 'from' => '254711222333', 'event' => 'connect', 'session' => ['sdp_type' => 'offer', 'sdp' => 'v=0']]]);
        $call = Call::withoutGlobalScopes()->first();

        $stranger = User::factory()->create();
        $stranger->attachToCompany(Company::create(['name' => 'Other', 'status' => 'active']), 'admin');

        $this->actingAs($stranger)->postJson("/admin/calls/{$call->id}/accept", ['sdp' => 'v=0'])->assertNotFound();
    }

    public function test_metas_not_a_cloud_api_number_error_explains_the_cause(): void
    {
        Http::fake(['*/pn-1/settings' => Http::response(['error' => ['message' => 'The phone number is not a valid Cloud API number', 'code' => 141000]], 400)]);
        $admin = User::factory()->create();
        $admin->attachToCompany($this->company, 'admin');

        $this->actingAs($admin)->post("/admin/phone-numbers/{$this->number->id}/calling", ['enabled' => true])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'not a Cloud API number') && str_contains($m, 'registration'));

        WhatsAppAccount::withoutGlobalScopes()->update(['connection_method' => WhatsAppAccount::METHOD_COEXISTENCE]);
        $this->actingAs($admin)->post("/admin/phone-numbers/{$this->number->id}/calling", ['enabled' => true])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'WhatsApp Business app') && str_contains($m, 'keep ringing on the phone'));
    }
}
