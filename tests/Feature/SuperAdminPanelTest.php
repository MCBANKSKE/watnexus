<?php

namespace Tests\Feature;

use App\Filament\SuperAdmin\Pages\SystemHealth;
use App\Filament\SuperAdmin\Resources\Companies\Pages\ListCompanies;
use App\Filament\SuperAdmin\Resources\Companies\Pages\ViewCompany;
use App\Filament\SuperAdmin\Resources\Messages\Pages\ListMessages;
use App\Filament\SuperAdmin\Resources\Users\Pages\ListUsers;
use App\Models\ApiKey;
use App\Models\Campaign;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\OtpVerification;
use App\Models\Plan;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppPhoneNumber;
use App\Services\Admin\ImpersonationService;
use App\Services\ApiKey\ApiKeyService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SuperAdminPanelTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected Company $company;

    protected User $owner;

    protected array $records = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['name' => 'Platform Admin']);
        $this->admin->assignRole(Role::findOrCreate('super_admin', 'web'));

        $this->company = Company::create(['name' => 'Acme Retail', 'email' => 'info@acme.test', 'status' => 'active']);
        $this->owner = User::factory()->create(['name' => 'Jane Owner', 'is_superadmin' => true]);
        $this->owner->attachToCompany($this->company, 'admin');
        $this->owner->assignRole(Role::findOrCreate('admin', 'web'));

        $account = WhatsAppAccount::create(['company_id' => $this->company->id, 'business_account_id' => 'waba-1', 'name' => 'Acme WABA', 'status' => 'connected', 'access_token' => 'tok', 'connection_method' => 'embedded_signup']);
        $number = WhatsAppPhoneNumber::create(['company_id' => $this->company->id, 'whatsapp_account_id' => $account->id, 'phone_number_id' => 'pn-1', 'phone_number' => '+254 700 000001', 'status' => 'connected', 'is_default' => true, 'quality_rating' => 'GREEN', 'metadata' => ['id' => 'pn-1', 'nested' => ['a' => 1]]]);
        $template = MessageTemplate::create(['company_id' => $this->company->id, 'name' => 'promo', 'category' => 'marketing', 'language' => 'en', 'status' => 'approved', 'body' => 'Hi {{1}}', 'header' => ['type' => 'text', 'text' => 'Hello']]);
        $contact = Contact::create(['company_id' => $this->company->id, 'name' => 'Customer One', 'phone' => '254711000001']);
        $conversation = Conversation::create(['company_id' => $this->company->id, 'whatsapp_phone_number_id' => $number->id, 'contact_id' => $contact->id, 'status' => 'open']);
        $message = Message::create(['company_id' => $this->company->id, 'conversation_id' => $conversation->id, 'whatsapp_phone_number_id' => $number->id, 'contact_id' => $contact->id, 'direction' => 'outbound', 'type' => 'template', 'status' => 'failed', 'body' => 'Hi Customer', 'error_code' => '131026', 'error_message' => 'Message undeliverable']);
        $campaign = Campaign::create(['company_id' => $this->company->id, 'name' => 'Launch', 'message_template_id' => $template->id, 'status' => 'scheduled', 'scheduled_at' => now()->addDay()]);
        $event = WebhookEvent::create(['company_id' => $this->company->id, 'event_type' => 'messages', 'status' => 'failed', 'payload' => ['statuses' => [['id' => 'x', 'status' => 'delivered']]], 'error_message' => 'boom']);
        $key = app(ApiKeyService::class)->generate($this->company, $this->owner, 'Website', ['*'])['api_key'];
        $otp = OtpVerification::create(['company_id' => $this->company->id, 'reference' => 'otp_abc', 'phone' => '254711000001', 'code_hash' => 'x', 'status' => 'pending', 'attempts' => 0, 'max_attempts' => 5, 'expires_at' => now()->addMinutes(5)]);
        $plan = Plan::create(['name' => 'starter', 'display_name' => 'Starter', 'price' => 1500, 'currency' => 'KES', 'billing_interval' => 'monthly', 'is_active' => true]);
        DB::table('api_request_logs')->insert(['company_id' => $this->company->id, 'api_key_id' => $key->id, 'method' => 'POST', 'endpoint' => 'api/v1/otp/generate', 'ip_address' => '1.2.3.4', 'status_code' => 201, 'response_time_ms' => 120, 'request_data' => '{"to":"254711000001"}', 'response_data' => '{"success":true}', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('failed_jobs')->insert(['uuid' => 'job-uuid-1', 'connection' => 'database', 'queue' => 'default', 'payload' => json_encode(['displayName' => 'App\\Jobs\\SendWhatsAppMessageJob']), 'exception' => "RuntimeException: boom\n#0 trace", 'failed_at' => now()]);

        $this->records = compact('account', 'number', 'template', 'message', 'campaign', 'event', 'key', 'otp', 'plan');
    }

    public function test_every_super_admin_page_renders(): void
    {
        $r = $this->records;
        $logId = DB::table('api_request_logs')->value('id');

        $urls = [
            '/super-admin',
            '/super-admin/system-health',
            '/super-admin/companies',
            '/super-admin/companies/create',
            "/super-admin/companies/{$this->company->id}",
            "/super-admin/companies/{$this->company->id}/edit",
            '/super-admin/users',
            '/super-admin/users/create',
            "/super-admin/users/{$this->owner->id}/edit",
            '/super-admin/plans',
            '/super-admin/plans/create',
            "/super-admin/plans/{$r['plan']->id}/edit",
            '/super-admin/whats-app-accounts',
            "/super-admin/whats-app-accounts/{$r['account']->id}",
            '/super-admin/phone-numbers',
            "/super-admin/phone-numbers/{$r['number']->id}",
            '/super-admin/templates',
            "/super-admin/templates/{$r['template']->id}",
            '/super-admin/campaigns',
            "/super-admin/campaigns/{$r['campaign']->id}",
            '/super-admin/messages',
            "/super-admin/messages/{$r['message']->id}",
            '/super-admin/otp-verifications',
            "/super-admin/otp-verifications/{$r['otp']->id}",
            '/super-admin/api-keys',
            "/super-admin/api-keys/{$r['key']->id}",
            '/super-admin/api-request-logs',
            "/super-admin/api-request-logs/{$logId}",
            '/super-admin/webhook-events',
            "/super-admin/webhook-events/{$r['event']->id}",
            '/super-admin/payments',
        ];

        app(\App\Services\Billing\BillingService::class)->handlePaybill([
            'TransID' => 'UNMATCHED1', 'TransAmount' => '2500', 'BillRefNumber' => 'TYPO1', 'MSISDN' => '254700000000',
        ]);

        foreach ($urls as $url) {
            $response = $this->actingAs($this->admin)->get($url);
            $this->assertSame(200, $response->status(), "{$url} returned {$response->status()}: ".substr((string) $response->exception?->getMessage(), 0, 300));
        }

        $this->actingAs($this->admin)->get('/super-admin/companies')->assertSee('Acme Retail');
        $this->actingAs($this->admin)->get('/super-admin/messages')->assertSee('Message undeliverable');
        $this->actingAs($this->admin)->get('/super-admin/system-health')->assertSee('SendWhatsAppMessageJob');
        $this->actingAs($this->admin)->get('/super-admin/payments')->assertSee('UNMATCHED1')->assertSee('— unmatched —');
    }

    public function test_company_users_cannot_open_the_super_admin_panel(): void
    {
        $this->actingAs($this->owner)->get('/super-admin')->assertForbidden();
        $this->actingAs($this->owner)->get('/super-admin/companies')->assertForbidden();
    }

    public function test_suspending_a_company_blocks_dashboard_api_and_campaigns(): void
    {
        Filament::setCurrentPanel('super-admin');

        Livewire::actingAs($this->admin)
            ->test(ViewCompany::class, ['record' => $this->company->id])
            ->callAction('suspend', data: ['reason' => 'Spam complaints'])
            ->assertHasNoActionErrors();

        $this->company->refresh();
        $this->assertSame('suspended', $this->company->status);
        $this->assertSame('Spam complaints', $this->company->metadata['suspension_reason']);

        $this->actingAs($this->owner)->get('/admin')->assertRedirect(route('account.suspended'));
        $this->actingAs($this->owner)->get('/account-suspended')->assertOk()->assertSee('Account suspended');

        $key = app(ApiKeyService::class)->generate($this->company, $this->owner, 'Another', ['*'])['plain_text_key'];
        auth()->logout();
        $this->withToken($key)->getJson('/api/v1/phone-numbers')->assertForbidden()->assertJsonFragment(['message' => 'This account is suspended. Contact support.']);

        $this->expectExceptionMessage('suspended');
        app(\App\Services\Campaign\SendCampaignService::class)->handle($this->records['campaign']);
    }

    public function test_reactivating_restores_access(): void
    {
        $this->company->update(['status' => 'suspended']);
        Filament::setCurrentPanel('super-admin');

        Livewire::actingAs($this->admin)
            ->test(ViewCompany::class, ['record' => $this->company->id])
            ->callAction('activate');

        $this->assertSame('active', $this->company->fresh()->status);
        $this->actingAs($this->owner)->get('/admin')->assertOk();
    }

    public function test_log_in_as_owner_and_return(): void
    {
        $this->actingAs($this->admin);
        app(ImpersonationService::class)->start($this->admin, $this->owner);

        $this->assertSame($this->owner->id, auth()->id());
        $this->get('/admin')->assertOk()->assertSee('Return to super admin');

        $this->get('/impersonate/stop')->assertRedirect('/super-admin/companies');
        $this->assertSame($this->admin->id, auth()->id());
        $this->assertFalse(session()->has(ImpersonationService::SESSION_KEY));
    }

    public function test_cannot_impersonate_another_super_admin(): void
    {
        $other = User::factory()->create();
        $other->assignRole('super_admin');

        $this->expectExceptionMessage('another super admin');
        app(ImpersonationService::class)->start($this->admin, $other);
    }

    public function test_deleting_a_company_requires_its_name(): void
    {
        Filament::setCurrentPanel('super-admin');

        Livewire::actingAs($this->admin)
            ->test(ViewCompany::class, ['record' => $this->company->id])
            ->callAction('deleteCompany', data: ['confirm_name' => 'wrong'])
            ->assertHasActionErrors(['confirm_name']);

        $this->assertDatabaseHas('companies', ['id' => $this->company->id]);

        Livewire::actingAs($this->admin)
            ->test(ViewCompany::class, ['record' => $this->company->id])
            ->callAction('deleteCompany', data: ['confirm_name' => 'Acme Retail'])
            ->assertHasNoActionErrors();

        $this->assertDatabaseMissing('companies', ['id' => $this->company->id]);
        $this->assertSame(0, DB::table('messages')->count());
        $this->assertDatabaseHas('users', ['id' => $this->owner->id]);
    }

    public function test_failed_message_can_be_retried(): void
    {
        Queue::fake();
        Filament::setCurrentPanel('super-admin');

        Livewire::actingAs($this->admin)
            ->test(ListMessages::class)
            ->callTableAction('retry', $this->records['message']);

        $this->assertSame('queued', $this->records['message']->fresh()->status);
        Queue::assertPushed(\App\Jobs\SendWhatsAppMessageJob::class);
    }

    public function test_lists_search_and_filter(): void
    {
        $other = Company::create(['name' => 'Beta Shop', 'status' => 'suspended']);
        Filament::setCurrentPanel('super-admin');

        Livewire::actingAs($this->admin)
            ->test(ListCompanies::class)
            ->assertCanSeeTableRecords([$this->company, $other])
            ->searchTable('Beta')
            ->assertCanSeeTableRecords([$other])
            ->assertCanNotSeeTableRecords([$this->company]);

        Livewire::actingAs($this->admin)
            ->test(ListUsers::class)
            ->filterTable('unverified')
            ->assertCanNotSeeTableRecords([$this->owner]);
    }

    public function test_system_health_lists_and_removes_failed_jobs(): void
    {
        Filament::setCurrentPanel('super-admin');

        Livewire::actingAs($this->admin)
            ->test(SystemHealth::class)
            ->assertSee('SendWhatsAppMessageJob')
            ->call('forgetJob', 'job-uuid-1');

        $this->assertSame(0, DB::table('failed_jobs')->count());
    }
}
