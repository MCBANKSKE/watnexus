<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Company;
use App\Models\Contact;
use App\Models\ContactList;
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
        $conversation = \App\Models\Conversation::create(['company_id' => $company->id, 'whatsapp_phone_number_id' => WhatsAppPhoneNumber::query()->value('id'), 'contact_id' => $nameless->id, 'status' => 'open']);
        $otherUser = User::factory()->create(['name' => 'Someone From Another Company']);

        Contact::create(['company_id' => $other->id, 'name' => 'Secret Other Customer', 'phone' => '254799999999', 'status' => 'active']);

        $this->actingAs($user);

        foreach ([
            '/admin',
            '/admin/whats-app-accounts',
            "/admin/whats-app-accounts/{$account->id}",
            '/admin/whats-app-accounts/create',
            '/admin/message-templates',
            '/admin/message-templates/create',
            "/admin/message-templates/{$template->id}",
            '/admin/contact-lists',
            '/admin/contact-lists/create',
            "/admin/contact-lists/{$list->id}/edit",
            '/admin/campaigns',
            '/admin/campaigns/create',
            "/admin/campaigns/{$campaign->id}",
            "/admin/campaigns/{$campaign->id}/edit",
            '/admin/api-keys',
            '/admin/conversations',
            '/admin/conversations/create',
            "/admin/conversations/{$conversation->id}",
            "/admin/conversations/{$conversation->id}/edit",
            '/admin/chat',
            '/admin/account',
            '/admin/business-profile',
        ] as $url) {
            $this->get($url)->assertOk();
        }

        $this->get('/admin/conversations')->assertSee('+254722000002');
        $this->get('/admin/conversations/create')->assertDontSee('Someone From Another Company');

        $this->get('/admin/contacts')
            ->assertOk()
            ->assertSee('Jane Customer')
            ->assertDontSee('Secret Other Customer');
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
