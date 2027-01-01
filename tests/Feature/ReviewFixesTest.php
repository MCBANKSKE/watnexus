<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Company;
use App\Models\MessageTemplate;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppPhoneNumber;
use App\Services\ApiKey\ApiKeyService;
use App\Services\Campaign\SendCampaignService;
use App\Services\WhatsApp\Templates\UploadTemplateSampleService;
use App\Support\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

/**
 * Fixes for the review findings on the template, sample-upload and
 * sender-choice work.
 */
class ReviewFixesTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected User $user;

    protected WhatsAppAccount $wabaA;

    protected WhatsAppAccount $wabaB;

    protected WhatsAppPhoneNumber $onA;

    protected WhatsAppPhoneNumber $onB;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.whatsapp.api_url', 'https://graph.example.test');
        config()->set('services.whatsapp.graph_version', 'v1.0');
        config()->set('services.whatsapp.app_id', 'app-123');

        $this->company = Company::create(['name' => 'Acme', 'status' => 'active']);
        $this->user = User::factory()->create(['is_superadmin' => true]);
        $this->user->attachToCompany($this->company, 'admin');

        $this->wabaA = WhatsAppAccount::create(['company_id' => $this->company->id, 'business_account_id' => 'waba-a', 'name' => 'A', 'status' => 'connected', 'access_token' => 'tok']);
        $this->wabaB = WhatsAppAccount::create(['company_id' => $this->company->id, 'business_account_id' => 'waba-b', 'name' => 'B', 'status' => 'connected', 'access_token' => 'tok']);
        $this->onA = WhatsAppPhoneNumber::create(['company_id' => $this->company->id, 'whatsapp_account_id' => $this->wabaA->id, 'phone_number_id' => 'pn-a', 'phone_number' => '+254 700 000001', 'status' => 'connected', 'is_default' => true]);
        $this->onB = WhatsAppPhoneNumber::create(['company_id' => $this->company->id, 'whatsapp_account_id' => $this->wabaB->id, 'phone_number_id' => 'pn-b', 'phone_number' => '+254 700 000002', 'status' => 'connected']);

        UploadTemplateSampleService::$resolver = null;
    }

    protected function tearDown(): void
    {
        UploadTemplateSampleService::$resolver = null;
        parent::tearDown();
    }

    protected function key(): string
    {
        return app(ApiKeyService::class)->generate($this->company, $this->user, 'Key '.uniqid(), ['*'])['plain_text_key'];
    }

    protected function api(string $key, string $method, string $uri, array $data = [])
    {
        app(CompanyContext::class)->forget();

        return $this->withToken($key)->json($method, $uri, $data);
    }

    public function test_only_public_addresses_count_as_public(): void
    {
        foreach (['127.0.0.1', '10.1.2.3', '172.16.0.1', '192.168.1.1', '169.254.169.254', '100.64.0.1', '0.0.0.0', '::1', 'fc00::1', 'fe80::1', '::ffff:127.0.0.1', '64:ff9b::a9fe:a9fe', '64:ff9b:1::1', '2002:a9fe:a9fe::', '2001:0:a9fe::1', '2001:db8::1', '::', '::a9fe:a9fe', 'ff02::1'] as $ip) {
            $this->assertFalse(UploadTemplateSampleService::isPublic($ip), $ip);
        }
        foreach (['8.8.8.8', '2606:4700:4700::1111'] as $ip) {
            $this->assertTrue(UploadTemplateSampleService::isPublic($ip), $ip);
        }
    }

    public function test_a_sample_link_to_a_private_server_is_never_fetched(): void
    {
        Http::fake();
        UploadTemplateSampleService::$resolver = fn () => ['10.0.0.5'];

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('public server');
        try {
            app(UploadTemplateSampleService::class)->sampleFor('IMAGE', 'https://internal.example.test/a.jpg');
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_a_sample_link_resolving_to_any_private_address_is_refused(): void
    {
        Http::fake();
        UploadTemplateSampleService::$resolver = fn () => ['8.8.8.8', '127.0.0.1'];

        $this->expectException(RuntimeException::class);
        app(UploadTemplateSampleService::class)->sampleFor('IMAGE', 'https://mixed.example.test/a.jpg');
    }

    public function test_a_public_sample_is_downloaded_and_an_oversized_one_is_refused(): void
    {
        UploadTemplateSampleService::$resolver = fn () => ['93.184.216.34'];
        Http::fake([
            'https://cdn.example.test/ok.jpg' => Http::response('JPEGDATA', 200, ['Content-Type' => 'image/jpeg']),
            'https://cdn.example.test/big.jpg' => Http::response('x', 200, ['Content-Length' => (string) (17 * 1024 * 1024)]),
            'https://cdn.example.test/long.jpg' => Http::response(str_repeat('x', 64), 200),
        ]);
        $service = app(UploadTemplateSampleService::class);

        $this->assertSame(['JPEGDATA', 'image/jpeg', 'ok.jpg'], $service->sampleFor('IMAGE', 'https://cdn.example.test/ok.jpg'));

        try {
            $service->sampleFor('IMAGE', 'https://cdn.example.test/big.jpg');
            $this->fail('An oversized sample was accepted.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('16 MB', $e->getMessage());
        }

        // A body longer than the cap is refused while reading, without a size header.
        (new \ReflectionProperty($service, 'maxFileSize'))->setValue($service, 10);
        $this->expectExceptionMessage('16 MB');
        $service->sampleFor('IMAGE', 'https://cdn.example.test/long.jpg');
    }

    public function test_a_media_template_send_needs_a_link_not_the_review_sample_handle(): void
    {
        $template = MessageTemplate::create([
            'company_id' => $this->company->id, 'name' => 'invoice_doc', 'category' => 'utility', 'language' => 'en',
            'status' => 'approved', 'body' => 'Hi {{1}}', 'header' => ['type' => 'document'],
            'components' => [['type' => 'HEADER', 'format' => 'DOCUMENT', 'example' => ['header_handle' => ['4::review-handle']]], ['type' => 'BODY', 'text' => 'Hi {{1}}']],
        ]);
        $template->recordAccount($this->wabaA->id, 'tpl-1', 'approved')->save();
        Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.1']]])]);
        $key = $this->key();

        $this->api($key, 'POST', '/api/v1/messages/send-template', ['to' => '254711000001', 'template' => 'invoice_doc', 'variables' => ['Jane']])
            ->assertStatus(422);
        Http::assertNothingSent();

        $this->api($key, 'POST', '/api/v1/messages/send-template', ['to' => '254711000001', 'template' => 'invoice_doc', 'variables' => ['Jane'], 'header_media_url' => 'https://example.com/i.pdf'])
            ->assertStatus(202);
    }

    public function test_an_empty_template_update_keeps_metas_rejection_reason(): void
    {
        $template = MessageTemplate::create([
            'company_id' => $this->company->id, 'name' => 'rejected_one', 'category' => 'utility', 'language' => 'en',
            'status' => 'rejected', 'rejection_reason' => 'INVALID_FORMAT', 'body' => 'Hi {{1}}',
        ]);

        $this->api($this->key(), 'PUT', "/api/v1/templates/{$template->id}", [])->assertStatus(422);

        $template->refresh();
        $this->assertSame('rejected', $template->status);
        $this->assertSame('INVALID_FORMAT', $template->rejection_reason);
    }

    public function test_otp_and_campaigns_check_the_template_on_the_senders_business_account(): void
    {
        $auth = MessageTemplate::create([
            'company_id' => $this->company->id, 'name' => 'login_code', 'category' => 'authentication', 'language' => 'en',
            'status' => 'approved', 'body' => '{{1}} is your code.',
        ]);
        $auth->recordAccount($this->wabaA->id, 'tpl-otp', 'approved')->save();
        $promo = MessageTemplate::create([
            'company_id' => $this->company->id, 'name' => 'promo', 'category' => 'marketing', 'language' => 'en',
            'status' => 'approved', 'body' => 'Hi {{1}}',
        ]);
        $promo->recordAccount($this->wabaA->id, 'tpl-promo', 'approved')->save();
        Http::fake(['*' => fn () => Http::response(['messages' => [['id' => 'wamid.'.uniqid()]]])]);
        $key = $this->key();

        $this->assertStringContainsString('another WhatsApp Business Account', $this->api($key, 'POST', '/api/v1/otp/generate', ['to' => '254711000001', 'phone_number_id' => 'pn-b'])
            ->assertStatus(422)->json('message'));
        // From a number on the account where it is approved, the code goes out.
        $this->api($key, 'POST', '/api/v1/otp/generate', ['to' => '254711000009', 'phone_number_id' => 'pn-a'])->assertCreated();

        $campaign = Campaign::create([
            'company_id' => $this->company->id, 'created_by' => $this->user->id, 'name' => 'Promo',
            'message_template_id' => $promo->id, 'status' => 'draft', 'whatsapp_phone_number_id' => $this->onB->id,
            'template_variables' => ['Jane'],
        ]);

        try {
            app(SendCampaignService::class)->handle($campaign);
            $this->fail('A campaign was sent from a number whose business account lacks the template.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('not approved on the WhatsApp Business Account', $e->getMessage());
        }
    }
}
