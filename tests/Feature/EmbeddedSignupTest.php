<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppPhoneNumber;
use App\Services\WhatsApp\Authentication\PhoneNumberOnboardingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EmbeddedSignupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.whatsapp.api_url', 'https://graph.example.test');
        config()->set('services.whatsapp.graph_version', 'v1.0');
        config()->set('services.whatsapp.app_id', 'app-1');
        config()->set('services.whatsapp.app_secret', 'secret-1');
        config()->set('services.whatsapp.oauth_config_id', 'config-1');
    }

    protected function companyUser(): array
    {
        $company = Company::create(['name' => 'Acme Ltd', 'status' => 'active']);
        $user = User::factory()->create(['is_superadmin' => true]);
        $user->attachToCompany($company, 'admin');

        return [$company, $user];
    }

    public function test_embedded_signup_connects_account_subscribes_webhooks_and_registers_number(): void
    {
        [$company, $user] = $this->companyUser();

        Http::fake([
            'https://graph.example.test/v1.0/oauth/access_token*' => Http::response(['access_token' => 'biz-token']),
            'https://graph.example.test/v1.0/waba-9/subscribed_apps' => Http::response(['success' => true]),
            'https://graph.example.test/v1.0/waba-9/phone_numbers*' => Http::response(['data' => [[
                'id' => 'pn-1',
                'display_phone_number' => '+254 700 000001',
                'verified_name' => 'Acme',
                'status' => 'PENDING',
            ]]]),
            'https://graph.example.test/v1.0/pn-1/register' => Http::response(['success' => true]),
            'https://graph.example.test/v1.0/waba-9*' => Http::response(['id' => 'waba-9', 'name' => 'Acme WABA']),
        ]);

        $this->actingAs($user)
            ->postJson(route('whatsapp.embedded-signup.complete'), [
                'code' => 'code-123',
                'waba_id' => 'waba-9',
                'phone_number_id' => 'pn-1',
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $account = WhatsAppAccount::withoutGlobalScopes()->firstOrFail();
        $this->assertSame($company->id, $account->company_id);
        $this->assertSame('embedded_signup', $account->connection_method);
        $this->assertSame('biz-token', $account->access_token);
        $this->assertSame('Acme WABA', $account->name);

        $number = WhatsAppPhoneNumber::withoutGlobalScopes()->where('phone_number_id', 'pn-1')->firstOrFail();
        $this->assertSame('connected', $number->status);
        $this->assertTrue($number->is_default);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $number->pin);

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'waba-9/subscribed_apps') && $r->method() === 'POST');
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), 'pn-1/register') && $r['messaging_product'] === 'whatsapp');
    }

    public function test_connect_page_renders_signup_options(): void
    {
        [, $user] = $this->companyUser();

        $this->actingAs($user)
            ->get(route('whatsapp.connect'))
            ->assertOk()
            ->assertSee('Continue with Facebook')
            ->assertSee('Link with QR code')
            ->assertSee('connect.facebook.net', false);
    }

    public function test_coexistence_numbers_are_not_re_registered(): void
    {
        [, $user] = $this->companyUser();

        Http::fake([
            'https://graph.example.test/v1.0/oauth/access_token*' => Http::response(['access_token' => 'biz-token']),
            'https://graph.example.test/v1.0/waba-9/subscribed_apps' => Http::response(['success' => true]),
            'https://graph.example.test/v1.0/waba-9/phone_numbers*' => Http::response(['data' => [[
                'id' => 'pn-1', 'display_phone_number' => '+254 700 000001', 'status' => 'CONNECTED',
            ]]]),
            'https://graph.example.test/v1.0/waba-9*' => Http::response(['id' => 'waba-9', 'name' => 'Acme WABA']),
        ]);

        $this->actingAs($user)
            ->postJson(route('whatsapp.embedded-signup.complete'), [
                'code' => 'code-123', 'waba_id' => 'waba-9', 'phone_number_id' => 'pn-1', 'mode' => 'coexistence',
            ])
            ->assertOk();

        $this->assertSame('coexistence', WhatsAppAccount::withoutGlobalScopes()->value('connection_method'));
        Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/register'));
    }

    public function test_waba_is_discovered_from_token_scopes_when_not_posted(): void
    {
        [, $user] = $this->companyUser();

        Http::fake([
            'https://graph.example.test/v1.0/oauth/access_token*' => Http::response(['access_token' => 'biz-token']),
            'https://graph.example.test/v1.0/debug_token*' => Http::response(['data' => ['granular_scopes' => [
                ['scope' => 'whatsapp_business_management', 'target_ids' => ['waba-7']],
            ]]]),
            'https://graph.example.test/v1.0/waba-7/subscribed_apps' => Http::response(['success' => true]),
            'https://graph.example.test/v1.0/waba-7/phone_numbers*' => Http::response(['data' => []]),
            'https://graph.example.test/v1.0/waba-7*' => Http::response(['id' => 'waba-7', 'name' => 'Found']),
        ]);

        $this->actingAs($user)
            ->postJson(route('whatsapp.embedded-signup.complete'), ['code' => 'code-123'])
            ->assertOk();

        $this->assertSame('waba-7', WhatsAppAccount::withoutGlobalScopes()->value('business_account_id'));
    }

    public function test_meta_errors_are_reported_to_the_user(): void
    {
        [, $user] = $this->companyUser();

        Http::fake([
            '*' => Http::response(['error' => ['message' => 'Invalid verification code format.', 'code' => 100]], 400),
        ]);

        $this->actingAs($user)
            ->postJson(route('whatsapp.embedded-signup.complete'), ['code' => 'bad'])
            ->assertStatus(422)
            ->assertJsonFragment(['success' => false]);

        $this->assertSame(0, WhatsAppAccount::withoutGlobalScopes()->count());
    }

    public function test_add_verify_and_register_a_new_phone_number(): void
    {
        [$company] = $this->companyUser();

        $account = WhatsAppAccount::create([
            'company_id' => $company->id,
            'business_account_id' => 'waba-1',
            'name' => 'Acme',
            'status' => 'connected',
            'access_token' => 'tok',
        ]);

        Http::fake([
            'https://graph.example.test/v1.0/waba-1/phone_numbers' => Http::response(['id' => 'pn-new']),
            'https://graph.example.test/v1.0/pn-new/request_code' => Http::response(['success' => true]),
            'https://graph.example.test/v1.0/pn-new/verify_code' => Http::response(['success' => true]),
            'https://graph.example.test/v1.0/pn-new/register' => Http::response(['success' => true]),
        ]);

        $service = app(PhoneNumberOnboardingService::class);
        $number = $service->add($account, '+254', '712 345 678', 'Acme');
        $service->requestCode($number, 'SMS');
        $service->verifyCode($number, '123-456');
        $service->register($number, '654321');

        $number->refresh();
        $this->assertSame('connected', $number->status);
        $this->assertSame('654321', $number->pin);
        $this->assertSame('VERIFIED', $number->code_verification_status);

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), 'waba-1/phone_numbers')
            && $r['cc'] === '254' && $r['phone_number'] === '712345678');
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), 'verify_code') && $r['code'] === '123456');
    }
}
