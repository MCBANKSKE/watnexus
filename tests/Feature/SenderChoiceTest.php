<?php

namespace Tests\Feature;

use App\Jobs\ProcessWebhookEventJob;
use App\Models\ApiKey;
use App\Models\Company;
use App\Models\MessageTemplate;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppPhoneNumber;
use App\Services\ApiKey\ApiKeyService;
use App\Support\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * A company with several WhatsApp numbers chooses which one sends: per
 * request, per API key, or the default sender. Templates are checked against
 * the sending number's business account.
 */
class SenderChoiceTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected User $user;

    protected WhatsAppAccount $wabaA;

    protected WhatsAppAccount $wabaB;

    protected WhatsAppPhoneNumber $first;

    protected WhatsAppPhoneNumber $second;

    protected WhatsAppPhoneNumber $other;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.whatsapp.api_url', 'https://graph.example.test');
        config()->set('services.whatsapp.graph_version', 'v1.0');

        $this->company = Company::create(['name' => 'Acme', 'status' => 'active']);
        $this->user = User::factory()->create(['is_superadmin' => true]);
        $this->user->attachToCompany($this->company, 'admin');

        $this->wabaA = WhatsAppAccount::create(['company_id' => $this->company->id, 'business_account_id' => 'waba-a', 'name' => 'Acme main', 'status' => 'connected', 'access_token' => 'tok']);
        $this->wabaB = WhatsAppAccount::create(['company_id' => $this->company->id, 'business_account_id' => 'waba-b', 'name' => 'Acme shop', 'status' => 'connected', 'access_token' => 'tok']);

        $this->first = WhatsAppPhoneNumber::create(['company_id' => $this->company->id, 'whatsapp_account_id' => $this->wabaA->id, 'phone_number_id' => 'pn-1', 'phone_number' => '+254 700 000001', 'status' => 'connected', 'is_default' => true]);
        // Same business account as the first number.
        $this->second = WhatsAppPhoneNumber::create(['company_id' => $this->company->id, 'whatsapp_account_id' => $this->wabaA->id, 'phone_number_id' => 'pn-2', 'phone_number' => '+254 700 000002', 'status' => 'connected', 'is_default' => false]);
        // A different business account.
        $this->other = WhatsAppPhoneNumber::create(['company_id' => $this->company->id, 'whatsapp_account_id' => $this->wabaB->id, 'phone_number_id' => 'pn-3', 'phone_number' => '+254 700 000003', 'status' => 'connected', 'is_default' => false]);

        $template = MessageTemplate::create([
            'company_id' => $this->company->id, 'name' => 'order_shipped', 'category' => 'utility',
            'language' => 'en', 'status' => 'approved', 'body' => 'Hi {{1}}, order {{2}} has shipped.',
        ]);
        $template->recordAccount($this->wabaA->id, 'tpl-a', 'approved')->save();

        Http::fake(['*' => fn () => Http::response(['messages' => [['id' => 'wamid.'.uniqid()]]])]);
    }

    /** @return array{0: string, 1: ApiKey} */
    protected function key(?WhatsAppPhoneNumber $sender = null): array
    {
        $result = app(ApiKeyService::class)->generate($this->company, $this->user, 'Key '.uniqid(), ['*']);
        $result['api_key']->update(['whatsapp_phone_number_id' => $sender?->id]);

        return [$result['plain_text_key'], $result['api_key']];
    }

    protected function api(string $key, string $method, string $uri, array $data = [])
    {
        app(CompanyContext::class)->forget();

        return $this->withToken($key)->json($method, $uri, $data);
    }

    protected function send(string $key, array $extra = [])
    {
        return $this->api($key, 'POST', '/api/v1/messages/send-template', $extra + [
            'to' => '254711000001', 'template' => 'order_shipped', 'variables' => ['Jane', 'A-1'],
        ]);
    }

    protected function assertSentFrom(string $phoneNumberId): void
    {
        Http::assertSent(fn (Request $r) => str_contains($r->url(), "/{$phoneNumberId}/messages"));
    }

    public function test_without_a_choice_the_default_sender_is_used_and_shown(): void
    {
        [$key] = $this->key();

        $this->send($key)->assertStatus(202)
            ->assertJsonPath('data.from.phone_number_id', 'pn-1')
            ->assertJsonPath('data.from.phone_number', '+254 700 000001');
        $this->assertSentFrom('pn-1');

        $numbers = $this->api($key, 'GET', '/api/v1/phone-numbers')->assertOk()->json('data');
        $this->assertSame(['pn-1'], collect($numbers)->where('sends_by_default', true)->pluck('phone_number_id')->all());
        $this->assertSame('waba-b', collect($numbers)->firstWhere('phone_number_id', 'pn-3')['business_account']['business_account_id']);
    }

    public function test_an_api_key_sends_from_its_own_number_and_a_request_can_still_pick_another(): void
    {
        [$key] = $this->key($this->second);

        $this->send($key)->assertStatus(202)->assertJsonPath('data.from.phone_number_id', 'pn-2');
        $this->assertSentFrom('pn-2');
        $this->assertTrue(collect($this->api($key, 'GET', '/api/v1/phone-numbers')->json('data'))->firstWhere('phone_number_id', 'pn-2')['sends_by_default']);

        $this->send($key, ['phone_number_id' => 'pn-1'])->assertStatus(202)->assertJsonPath('data.from.phone_number_id', 'pn-1');
    }

    public function test_a_key_whose_number_is_no_longer_connected_falls_back_to_the_default_sender(): void
    {
        [$key] = $this->key($this->second);
        $this->second->update(['status' => 'disconnected']);

        $this->send($key)->assertStatus(202)->assertJsonPath('data.from.phone_number_id', 'pn-1');
    }

    public function test_a_template_missing_on_the_senders_business_account_is_refused_clearly(): void
    {
        [$key] = $this->key($this->other);

        $this->send($key)->assertStatus(422)
            ->assertJsonPath('errors.template.0', 'not_approved_for_sender')
            ->assertJsonFragment(['success' => false]);
        Http::assertNothingSent();

        // A number on the same business account as the approved copy works.
        $this->send($key, ['phone_number_id' => 'pn-2'])->assertStatus(202);
    }

    public function test_templates_show_their_status_for_the_sending_number_and_can_be_submitted_for_it(): void
    {
        [$key] = $this->key($this->other);
        $template = MessageTemplate::query()->withoutGlobalScopes()->where('name', 'order_shipped')->first();

        $listed = collect($this->api($key, 'GET', '/api/v1/templates')->assertOk()->json('data'))->firstWhere('name', 'order_shipped');
        $this->assertSame('approved', $listed['status']);
        $this->assertSame('missing', $listed['status_for_sender']);
        $this->assertSame('pn-3', $listed['sender']);
        $this->assertSame('waba-a', $listed['business_accounts'][0]['business_account_id']);

        $this->assertSame('approved', $this->api($key, 'GET', '/api/v1/templates/'.$template->id.'?phone_number_id=pn-1')->json('data.status_for_sender'));

        // Approved on its first account, so a plain submit is refused...
        [$plain] = $this->key();
        $this->api($plain, 'POST', "/api/v1/templates/{$template->id}/submit")->assertStatus(422);

        // ...but it can be submitted to the other number's business account.
        Http::fake(['https://graph.example.test/v1.0/waba-b/message_templates' => Http::response(['id' => 'tpl-b', 'status' => 'PENDING', 'category' => 'UTILITY'])]);
        $this->api($key, 'POST', "/api/v1/templates/{$template->id}/submit", ['phone_number_id' => 'pn-3'])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.status_for_sender', 'pending');
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/waba-b/message_templates'));

        $template->refresh();
        $this->assertSame('approved', $template->statusForAccount($this->wabaA->id));
        $this->assertSame('pending', $template->statusForAccount($this->wabaB->id));
    }

    public function test_a_template_status_webhook_updates_the_right_business_account(): void
    {
        $template = MessageTemplate::query()->withoutGlobalScopes()->where('name', 'order_shipped')->first();
        $template->recordAccount($this->wabaB->id, 'tpl-b', 'pending')->save();

        $job = new ProcessWebhookEventJob(new WebhookEvent);
        $method = new \ReflectionMethod($job, 'handleTemplateStatus');
        $method->invoke($job, ['event' => 'APPROVED', 'message_template_id' => 'tpl-a']);
        $method->invoke($job, ['event' => 'REJECTED', 'message_template_id' => 'tpl-b', 'reason' => 'INVALID_FORMAT']);

        $template->refresh();
        $this->assertSame('approved', $template->statusForAccount($this->wabaA->id));
        $this->assertSame('rejected', $template->statusForAccount($this->wabaB->id));
        // Still approved overall, because one account has it approved.
        $this->assertSame('approved', $template->status);
    }

    public function test_the_api_keys_page_sets_a_keys_sending_number(): void
    {
        [, $apiKey] = $this->key();
        $foreign = Company::create(['name' => 'Other', 'status' => 'active']);
        $foreignAccount = WhatsAppAccount::create(['company_id' => $foreign->id, 'business_account_id' => 'waba-x', 'name' => 'Other', 'status' => 'connected', 'access_token' => 'tok']);
        $foreignNumber = WhatsAppPhoneNumber::create(['company_id' => $foreign->id, 'whatsapp_account_id' => $foreignAccount->id, 'phone_number_id' => 'pn-x', 'phone_number' => '+254 799 000000', 'status' => 'connected']);

        $this->actingAs($this->user);
        $this->get('/admin/api-keys')->assertOk();

        $this->post("/admin/api-keys/{$apiKey->id}/sender", ['sender_id' => $this->other->id])->assertRedirect();
        $this->assertSame($this->other->id, $apiKey->fresh()->whatsapp_phone_number_id);

        $this->get('/admin/phone-numbers')->assertOk()->assertInertia(fn ($page) => $page
            ->where('numbers', fn ($numbers) => collect($numbers)->firstWhere('phone_number_id', 'pn-3')['api_keys'] === [$apiKey->name]));

        $this->post("/admin/api-keys/{$apiKey->id}/sender", ['sender_id' => $foreignNumber->id])->assertSessionHasErrors('sender_id');
        $this->assertSame($this->other->id, $apiKey->fresh()->whatsapp_phone_number_id);

        $this->post("/admin/api-keys/{$apiKey->id}/sender", ['sender_id' => null])->assertRedirect();
        $this->assertNull($apiKey->fresh()->whatsapp_phone_number_id);
    }
}
