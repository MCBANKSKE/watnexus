<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Company;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\Conversation;
use App\Models\MessageTemplate;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppPhoneNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Every admin page a company uses must render for a company admin and
 * only show that company's data.
 */
class AdminPanelSmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_admin_pages_render_and_are_tenant_scoped(): void
    {
        [$company, $user] = $this->companyAdmin('Acme');
        [$other] = $this->companyAdmin('Other Co');

        $account = WhatsAppAccount::create([
            'company_id' => $company->id, 'business_account_id' => 'waba-1', 'name' => 'Acme WABA',
            'status' => 'connected', 'access_token' => 'tok',
        ]);
        WhatsAppPhoneNumber::create([
            'company_id' => $company->id, 'whatsapp_account_id' => $account->id,
            'phone_number_id' => 'pn-1', 'phone_number' => '+254 700 000001', 'status' => 'connected', 'is_default' => true,
        ]);
        $template = MessageTemplate::create([
            'company_id' => $company->id, 'name' => 'promo_offer', 'category' => 'marketing',
            'language' => 'en', 'status' => 'approved', 'body' => 'Hi {{1}}, enjoy {{2}} off!',
        ]);
        $list = ContactList::create(['company_id' => $company->id, 'name' => 'VIP customers', 'is_active' => true]);
        $contact = Contact::create(['company_id' => $company->id, 'name' => 'Jane Customer', 'phone' => '+254711000001', 'status' => 'active']);
        $list->contacts()->attach($contact);
        $campaign = Campaign::create([
            'company_id' => $company->id, 'created_by' => $user->id, 'name' => 'Black Friday',
            'message_template_id' => $template->id, 'status' => 'draft', 'template_variables' => ['{{contact.first_name}}', '20%'],
        ]);
        $campaign->contactLists()->attach($list);

        // Contacts created from replies / the API have no name.
        $nameless = Contact::create(['company_id' => $company->id, 'phone' => '254722000002', 'status' => 'active']);
        $conversation = Conversation::create(['company_id' => $company->id, 'whatsapp_phone_number_id' => WhatsAppPhoneNumber::query()->value('id'), 'contact_id' => $nameless->id, 'status' => 'open']);
        $otherUser = User::factory()->create(['name' => 'Someone From Another Company']);

        Contact::create(['company_id' => $other->id, 'name' => 'Secret Other Customer', 'phone' => '254799999999', 'status' => 'active']);

        $this->actingAs($user);

        foreach ([
            '/admin',
            '/admin/chat',
            '/admin/calls',
            '/admin/contacts',
            '/admin/contacts/create',
            "/admin/contacts/{$contact->id}/edit",
            '/admin/contact-lists',
            "/admin/contact-lists/{$list->id}",
            '/admin/templates',
            '/admin/templates/create',
            "/admin/templates/{$template->id}",
            '/admin/campaigns',
            '/admin/campaigns/create',
            "/admin/campaigns/{$campaign->id}",
            "/admin/campaigns/{$campaign->id}/edit",
            '/admin/history',
            '/admin/phone-numbers',
            '/admin/whatsapp-accounts',
            '/admin/business-profile',
            '/admin/team',
            '/admin/billing',
            '/admin/api-keys',
            '/admin/account',
        ] as $url) {
            $response = $this->get($url);
            $this->assertSame(200, $response->status(), "{$url} returned {$response->status()}: ".substr((string) $response->exception?->getMessage(), 0, 300));
        }

        $this->get('/admin/history')->assertSee('+254722000002')->assertDontSee('Someone From Another Company');
        $this->get('/admin/team')->assertDontSee('Someone From Another Company');

        $this->get('/admin/contacts')
            ->assertOk()
            ->assertSee('Jane Customer')
            ->assertDontSee('Secret Other Customer');

        // Another company's records are not reachable by id.
        $foreign = Contact::withoutGlobalScopes()->where('company_id', $other->id)->firstOrFail();
        $this->get("/admin/contacts/{$foreign->id}/edit")->assertNotFound();
    }

    /**
     * @return array{0: Company, 1: User}
     */
    protected function companyAdmin(string $name): array
    {
        $company = Company::create(['name' => $name, 'status' => 'active']);
        $user = User::factory()->create(['is_superadmin' => true]);
        $user->attachToCompany($company, 'admin');
        $user->assignRole(Role::findOrCreate('admin', 'web'));

        return [$company, $user];
    }
}
