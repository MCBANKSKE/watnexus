<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Contact;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\OtpVerification;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppPhoneNumber;
use App\Services\ApiKey\ApiKeyService;
use App\Support\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * What a company's developers do: send OTPs and messages from their own
 * system with an API key, and receive delivery / reply webhooks.
 */
class IntegrationApiTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected string $key;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.whatsapp.api_url', 'https://graph.example.test');
        config()->set('services.whatsapp.graph_version', 'v1.0');
        config()->set('services.whatsapp.app_secret', 'meta-secret');

        $this->company = Company::create(['name' => 'Acme', 'status' => 'active']);
        $user = User::factory()->create(['is_superadmin' => true]);
        $user->attachToCompany($this->company, 'admin');

        $account = WhatsAppAccount::create([
            'company_id' => $this->company->id, 'business_account_id' => 'waba-1',
            'name' => 'Acme', 'status' => 'connected', 'access_token' => 'tok',
        ]);

        WhatsAppPhoneNumber::create([
            'company_id' => $this->company->id, 'whatsapp_account_id' => $account->id,
            'phone_number_id' => 'pn-1', 'phone_number' => '+254 700 000000', 'status' => 'connected', 'is_default' => true,
        ]);

        MessageTemplate::create([
            'company_id' => $this->company->id, 'name' => 'login_code', 'category' => 'authentication',
            'language' => 'en', 'status' => 'approved', 'body' => '{{1}} is your verification code.',
        ]);

        $this->key = app(ApiKeyService::class)->generate($this->company, $user, 'Prod', ['*'])['plain_text_key'];
    }

    protected function api(string $method, string $uri, array $data = [])
    {
        app(CompanyContext::class)->forget();

        return $this->withToken($this->key)->json($method, $uri, $data);
    }

    public function test_otp_is_sent_with_the_authentication_template_and_can_be_verified(): void
    {
        $sentCode = null;
        Http::fake([
            'https://graph.example.test/v1.0/pn-1/messages' => function (Request $request) use (&$sentCode) {
                $sentCode = $request['template']['components'][0]['parameters'][0]['text'];

                return Http::response(['messages' => [['id' => 'wamid.OTP1']]]);
            },
        ]);

        $response = $this->api('POST', '/api/v1/otp/generate', ['to' => '+254 711 000001'])
            ->assertCreated()
            ->assertJsonPath('data.to', '254711000001')
            ->assertJsonPath('data.delivery_status', 'sent');

        $reference = $response->json('data.reference');
        $this->assertMatchesRegularExpression('/^\d{6}$/', $sentCode);

        Http::assertSent(fn (Request $r) => $r['template']['name'] === 'login_code'
            && $r['template']['components'][1]['type'] === 'button'
            && $r['template']['components'][1]['parameters'][0]['text'] === $sentCode);

        // The plain code is never stored.
        $this->assertNotSame($sentCode, OtpVerification::withoutGlobalScopes()->value('code_hash'));

        $this->api('POST', '/api/v1/otp/verify', ['reference' => $reference, 'code' => '000000'.($sentCode === '000000' ? '1' : '')])
            ->assertStatus(400)
            ->assertJsonPath('errors.attempts_remaining', 4);

        $this->api('POST', '/api/v1/otp/verify', ['reference' => $reference, 'code' => $sentCode])
            ->assertOk()
            ->assertJsonPath('data.verified', true);

        // Codes are single use.
        $this->api('POST', '/api/v1/otp/verify', ['reference' => $reference, 'code' => $sentCode])
            ->assertStatus(400);
    }

    public function test_otp_can_be_verified_by_phone_number(): void
    {
        $sentCode = null;
        Http::fake(['*' => function (Request $request) use (&$sentCode) {
            $sentCode = $request['template']['components'][0]['parameters'][0]['text'];

            return Http::response(['messages' => [['id' => 'wamid.OTP2']]]);
        }]);

        $this->api('POST', '/api/v1/otp/generate', ['to' => '254711000001'])->assertCreated();

        $this->api('POST', '/api/v1/otp/verify', ['to' => '+254711000001', 'code' => $sentCode])
            ->assertOk();
    }

    public function test_otp_delivery_failure_is_reported(): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => 'Template name does not exist', 'code' => 132001]], 404)]);

        $this->api('POST', '/api/v1/otp/generate', ['to' => '254711000001'])
            ->assertStatus(502)
            ->assertJsonFragment(['success' => false]);

        $this->assertSame('failed', OtpVerification::withoutGlobalScopes()->value('status'));
    }

    public function test_otp_requests_are_throttled_per_phone_number(): void
    {
        Http::fake(['*' => fn () => Http::response(['messages' => [['id' => 'wamid.'.uniqid('', true)]]])]);

        for ($i = 0; $i < 5; $i++) {
            $this->api('POST', '/api/v1/otp/generate', ['to' => '254711000001'])->assertCreated();
        }

        $this->api('POST', '/api/v1/otp/generate', ['to' => '254711000001'])->assertStatus(429);
    }

    public function test_template_and_text_messages_can_be_sent_and_tracked(): void
    {
        MessageTemplate::create([
            'company_id' => $this->company->id, 'name' => 'order_shipped', 'category' => 'utility',
            'language' => 'en', 'status' => 'approved', 'body' => 'Hi {{1}}, order {{2}} has shipped.',
        ]);

        Http::fake(['*' => Http::sequence()
            ->push(['messages' => [['id' => 'wamid.T1']]])
            ->push(['messages' => [['id' => 'wamid.T2']]])]);

        $id = $this->api('POST', '/api/v1/messages/send-template', [
            'to' => '254711000001',
            'template' => 'order_shipped',
            'variables' => ['Jane', 'A-1001'],
            'reference' => 'order-1001',
        ])->assertStatus(202)->json('data.id');

        Http::assertSent(fn (Request $r) => $r['template']['components'][0]['parameters'][1]['text'] === 'A-1001');

        $this->api('GET', "/api/v1/messages/{$id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'sent')
            ->assertJsonPath('data.whatsapp_message_id', 'wamid.T1')
            ->assertJsonPath('data.body', 'Hi Jane, order A-1001 has shipped.')
            ->assertJsonPath('data.reference', 'order-1001');

        $this->api('POST', '/api/v1/messages/send', ['to' => '254711000001', 'message' => 'Thanks!'])
            ->assertStatus(202);

        Http::assertSent(fn (Request $r) => ($r['type'] ?? null) === 'text' && $r['text']['body'] === 'Thanks!');

        $this->api('POST', '/api/v1/messages/send-template', ['to' => '254711000001', 'template' => 'order_shipped', 'variables' => ['only-one']])
            ->assertStatus(422);

        $this->api('GET', '/api/v1/phone-numbers')
            ->assertOk()
            ->assertJsonPath('data.0.phone_number_id', 'pn-1');
    }

    public function test_status_updates_and_replies_are_forwarded_to_the_company_webhook(): void
    {
        $this->company->update(['settings' => ['webhook' => ['url' => 'https://customer.example.test/hook', 'secret' => 'shh']]]);

        Http::fake([
            'https://graph.example.test/*' => Http::response(['messages' => [['id' => 'wamid.F1']]]),
            'https://customer.example.test/*' => Http::response(['ok' => true]),
        ]);

        $this->api('POST', '/api/v1/messages/send', ['to' => '254711000001', 'message' => 'Hello'])->assertStatus(202);

        // Meta posts a delivery receipt and a reply to the platform webhook.
        $payload = json_encode(['object' => 'whatsapp_business_account', 'entry' => [[
            'id' => 'waba-1',
            'changes' => [[
                'field' => 'messages',
                'value' => [
                    'metadata' => ['phone_number_id' => 'pn-1'],
                    'statuses' => [['id' => 'wamid.F1', 'status' => 'delivered']],
                    'contacts' => [['wa_id' => '254711000001', 'profile' => ['name' => 'Jane']]],
                    'messages' => [['id' => 'wamid.IN1', 'from' => '254711000001', 'type' => 'text', 'text' => ['body' => 'Yes please']]],
                ],
            ]],
        ]]]);

        $this->call('POST', '/api/v1/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $payload, 'meta-secret'),
        ], $payload)->assertOk();

        // Inbound reply matched the existing contact (no duplicate).
        $this->assertSame(1, Contact::withoutGlobalScopes()->count());
        $this->assertSame('Jane', Contact::withoutGlobalScopes()->value('whatsapp_name'));
        $this->assertSame('delivered', Message::withoutGlobalScopes()->where('whatsapp_message_id', 'wamid.F1')->value('status'));

        $forwarded = collect(Http::recorded())
            ->map(fn ($pair) => $pair[0])
            ->filter(fn (Request $r) => str_starts_with($r->url(), 'https://customer.example.test'));

        $this->assertEqualsCanonicalizing(
            ['message.sent', 'message.delivered', 'message.received'],
            $forwarded->map(fn (Request $r) => $r['event'])->all()
        );

        $received = $forwarded->first(fn (Request $r) => $r['event'] === 'message.received');
        $this->assertSame('Yes please', $received['data']['body']);
        $this->assertSame(
            'sha256='.hash_hmac('sha256', $received->body(), 'shh'),
            $received->header('X-WatNexus-Signature')[0]
        );
    }

    public function test_opted_out_contacts_are_never_messaged_through_the_api(): void
    {
        MessageTemplate::create([
            'company_id' => $this->company->id, 'name' => 'order_shipped', 'category' => 'utility',
            'language' => 'en', 'status' => 'approved', 'body' => 'Hi {{1}}, order {{2}} has shipped.',
        ]);
        Contact::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'phone' => '254711000002', 'status' => 'blocked']);

        Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.X']]])]);

        $this->api('POST', '/api/v1/messages/send-template', ['to' => '+254 711 000002', 'template' => 'order_shipped', 'variables' => ['Jane', 'A-1']])
            ->assertStatus(422)
            ->assertJsonPath('errors.to.0', 'opted_out');
        $this->api('POST', '/api/v1/messages/send', ['to' => '254711000002', 'message' => 'Hi'])
            ->assertStatus(422);

        Http::assertNothingSent();
        $this->assertSame(0, Message::withoutGlobalScopes()->count());
    }

    public function test_a_stop_reply_opts_the_contact_out_and_start_opts_them_back_in(): void
    {
        Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.Y']]])]);

        $reply = function (string $id, string $text) {
            $payload = json_encode(['object' => 'whatsapp_business_account', 'entry' => [[
                'id' => 'waba-1',
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'metadata' => ['phone_number_id' => 'pn-1'],
                        'contacts' => [['wa_id' => '254711000003', 'profile' => ['name' => 'Sam']]],
                        'messages' => [['id' => $id, 'from' => '254711000003', 'type' => 'text', 'text' => ['body' => $text]]],
                    ],
                ]],
            ]]]);

            $this->call('POST', '/api/v1/webhooks/whatsapp', [], [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $payload, 'meta-secret'),
            ], $payload)->assertOk();

            return Contact::withoutGlobalScopes()->where('phone', '254711000003')->first();
        };

        $this->assertSame('active', $reply('wamid.S0', 'Stop by at 5 please')->status);
        $this->assertSame('blocked', $reply('wamid.S1', ' stop. ')->status);

        $this->api('POST', '/api/v1/messages/send', ['to' => '254711000003', 'message' => 'Hi'])->assertStatus(422);

        $this->assertSame('active', $reply('wamid.S2', 'START')->status);
        $this->api('POST', '/api/v1/messages/send', ['to' => '254711000003', 'message' => 'Welcome back'])->assertStatus(202);

        // A block the business set by hand is not undone by START.
        Contact::withoutGlobalScopes()->where('phone', '254711000003')->update(['status' => 'blocked', 'metadata' => null]);
        $this->assertSame('blocked', $reply('wamid.S3', 'start')->status);
    }
}
