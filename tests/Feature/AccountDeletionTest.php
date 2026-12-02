<?php

namespace Tests\Feature;

use App\Filament\Pages\AccountSettings;
use App\Models\Campaign;
use App\Models\Company;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppPhoneNumber;
use App\Services\Account\AccountDeletionService;
use App\Services\ApiKey\ApiKeyService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: Company, 1: User}
     */
    protected function companyWithData(string $name): array
    {
        $company = Company::create(['name' => $name, 'status' => 'active']);
        $user = User::factory()->create(['is_superadmin' => true, 'password' => 'supersecret1']);
        $user->attachToCompany($company, 'admin');
        $user->assignRole(Role::findOrCreate('admin', 'web'));

        $account = WhatsAppAccount::create(['company_id' => $company->id, 'business_account_id' => 'waba-'.$name, 'name' => $name, 'status' => 'connected', 'access_token' => 'tok']);
        $number = WhatsAppPhoneNumber::create(['company_id' => $company->id, 'whatsapp_account_id' => $account->id, 'phone_number_id' => 'pn-'.$name, 'phone_number' => '+254700000000', 'status' => 'connected']);
        $template = MessageTemplate::create(['company_id' => $company->id, 'name' => 'promo', 'category' => 'marketing', 'language' => 'en', 'status' => 'approved', 'body' => 'Hi']);
        $contact = Contact::create(['company_id' => $company->id, 'name' => 'Jane', 'phone' => '254711000001']);
        $list = ContactList::create(['company_id' => $company->id, 'name' => 'VIP', 'is_active' => true]);
        $list->contacts()->attach($contact);
        $conversation = Conversation::create(['company_id' => $company->id, 'whatsapp_phone_number_id' => $number->id, 'contact_id' => $contact->id, 'status' => 'open']);
        $message = Message::create(['company_id' => $company->id, 'conversation_id' => $conversation->id, 'whatsapp_phone_number_id' => $number->id, 'contact_id' => $contact->id, 'direction' => 'inbound', 'type' => 'text', 'status' => 'delivered', 'body' => 'private customer text']);
        $campaign = Campaign::create(['company_id' => $company->id, 'name' => 'C', 'message_template_id' => $template->id, 'status' => 'completed']);
        $campaign->contacts()->attach($contact->id, ['status' => 'sent']);
        $campaign->messages()->attach($message->id);
        WebhookEvent::create(['company_id' => $company->id, 'event_type' => 'messages', 'status' => 'processed', 'payload' => ['text' => 'private customer text']]);
        app(ApiKeyService::class)->generate($company, $user, 'Key', ['*']);

        return [$company, $user];
    }

    public function test_deleting_the_only_member_removes_the_company_and_all_its_data(): void
    {
        Http::fake(['*' => Http::response(['success' => true])]);

        [$company, $user] = $this->companyWithData('Acme');
        [$other] = $this->companyWithData('Other');

        app(AccountDeletionService::class)->delete($user);

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('companies', ['id' => $company->id]);

        foreach (['whatsapp_accounts', 'whatsapp_phone_numbers', 'message_templates', 'contacts', 'contact_lists',
            'conversations', 'messages', 'campaigns', 'webhook_events', 'api_keys', 'company_user'] as $table) {
            $this->assertSame(0, DB::table($table)->where('company_id', $company->id)->count(), "{$table} not cleaned");
            $this->assertGreaterThan(0, DB::table($table)->where('company_id', $other->id)->count(), "{$table} of another company was touched");
        }

        $this->assertSame(0, DB::table('webhook_events')->whereNull('company_id')->count());
        $this->assertSame(1, DB::table('campaign_contact')->count());
        $this->assertSame(1, DB::table('contact_list_contact')->count());

        // Meta is told to stop sending this company's webhooks.
        Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_contains($r->url(), 'waba-Acme/subscribed_apps'));
    }

    public function test_a_member_with_colleagues_only_removes_their_own_login(): void
    {
        Http::fake();

        [$company, $owner] = $this->companyWithData('Acme');
        $colleague = User::factory()->create();
        $colleague->attachToCompany($company, 'member');

        $result = app(AccountDeletionService::class)->delete($owner);

        $this->assertSame(['Acme'], $result['companies_left']);
        $this->assertDatabaseMissing('users', ['id' => $owner->id]);
        $this->assertDatabaseHas('companies', ['id' => $company->id]);
        $this->assertSame(1, DB::table('contacts')->where('company_id', $company->id)->count());
        Http::assertNothingSent();
    }

    public function test_account_settings_page_deletes_account_after_password_and_confirmation(): void
    {
        Http::fake(['*' => Http::response(['success' => true])]);
        [$company, $user] = $this->companyWithData('Acme');

        $this->actingAs($user)->get('/admin/account')->assertOk()->assertSee('Delete account');

        Filament::setCurrentPanel('admin');

        Livewire::actingAs($user)
            ->test(AccountSettings::class)
            ->callAction('deleteAccount', data: ['password' => 'wrong-password', 'confirmation' => 'DELETE'])
            ->assertHasActionErrors(['password']);

        $this->assertDatabaseHas('users', ['id' => $user->id]);

        Livewire::actingAs($user)
            ->test(AccountSettings::class)
            ->callAction('deleteAccount', data: ['password' => 'supersecret1', 'confirmation' => 'nope'])
            ->assertHasActionErrors(['confirmation']);

        Livewire::actingAs($user)
            ->test(AccountSettings::class)
            ->callAction('deleteAccount', data: ['password' => 'supersecret1', 'confirmation' => 'DELETE'])
            ->assertHasNoActionErrors()
            ->assertRedirect(route('home'));

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('companies', ['id' => $company->id]);
    }
}
