<?php

namespace Tests\Feature;

use App\Filament\Pages\Billing;
use App\Filament\Pages\Chat;
use App\Filament\Pages\Team;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Plan;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppPhoneNumber;
use App\Notifications\TeamInvitationNotification;
use App\Services\ApiKey\ApiKeyService;
use App\Services\Billing\BillingService;
use App\Services\Team\TeamService;
use App\Support\CompanyContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TeamTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('admin');
        Notification::fake();
        Queue::fake();
        Http::fake();

        $this->company = Company::create(['name' => 'Mama Mboga', 'status' => 'active']);
        $this->admin = User::factory()->create(['name' => 'Owner Wanjiku', 'is_superadmin' => true]);
        $this->admin->attachToCompany($this->company, 'admin');
        $this->admin->assignRole(Role::findOrCreate('admin', 'web'));
    }

    protected function team(): TeamService
    {
        return app(TeamService::class);
    }

    protected function agent(string $name = 'Agent Otieno'): User
    {
        return $this->team()->addMember($this->company, $name, strtolower(str_replace(' ', '.', $name)).'@example.test', 'password-123', 'member');
    }

    protected function invite(string $email = 'kevin@example.test', string $role = 'member'): string
    {
        [, $token] = $this->team()->invite($this->company, $email, $role, $this->admin, 'Kevin');

        return $token;
    }

    public function test_invitation_email_is_sent_and_a_new_person_can_join(): void
    {
        $token = $this->invite();

        Notification::assertSentTo(new AnonymousNotifiable, TeamInvitationNotification::class,
            fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'kevin@example.test');

        $this->get(route('team.invitations.show', $token))
            ->assertOk()->assertSee('Join Mama Mboga')->assertSee('Choose a password');

        $this->post(route('team.invitations.accept', $token), [
            'name' => 'Kevin Mutua', 'password' => 'secret-pass-1', 'password_confirmation' => 'secret-pass-1',
        ])->assertRedirect('/admin');

        $kevin = User::where('email', 'kevin@example.test')->firstOrFail();
        $this->assertAuthenticatedAs($kevin);
        $this->assertSame('member', $kevin->roleIn($this->company));
        $this->assertNotNull($kevin->email_verified_at);
        $this->assertFalse((bool) $kevin->is_superadmin);
        $this->assertNotNull(TeamInvitation::first()->accepted_at);

        // The link is single-use.
        auth()->logout();
        $this->get(route('team.invitations.show', $token))->assertSee('no longer valid');

        // Agents land in the panel.
        $this->actingAs($kevin)->get('/admin')->assertOk();
    }

    public function test_existing_account_must_log_in_to_accept(): void
    {
        $existing = User::factory()->create(['email' => 'kevin@example.test', 'password' => 'secret-pass-1']);
        $existing->assignRole(Role::findOrCreate('pending_company_setup', 'web'));
        $token = $this->invite();

        $this->get(route('team.invitations.show', $token))->assertSee('Log in to accept');

        // Logging in returns them to the invitation instead of company setup.
        $this->post(route('login'), ['email' => 'kevin@example.test', 'password' => 'secret-pass-1'])
            ->assertRedirect(route('team.invitations.show', $token));

        $this->post(route('team.invitations.accept', $token))->assertRedirect('/admin');
        $this->assertSame('member', $existing->fresh()->roleIn($this->company));
        $this->assertFalse($existing->fresh()->hasRole('pending_company_setup'));
    }

    public function test_invitation_for_someone_else_or_expired_is_refused(): void
    {
        $token = $this->invite();
        $other = User::factory()->create();

        $this->actingAs($other)->get(route('team.invitations.show', $token))->assertSee('This invitation is for kevin@example.test');
        $this->actingAs($other)->post(route('team.invitations.accept', $token))->assertRedirect(route('team.invitations.show', $token));
        $this->assertFalse($other->fresh()->belongsToCompany($this->company));

        auth()->logout();
        $this->travel(TeamService::INVITATION_DAYS + 1)->days();
        $this->get(route('team.invitations.show', $token))->assertSee('expired');
    }

    public function test_people_in_another_company_cannot_be_invited(): void
    {
        $other = Company::create(['name' => 'Other', 'status' => 'active']);
        User::factory()->create(['email' => 'busy@example.test'])->attachToCompany($other, 'admin');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('already belongs to another company');
        $this->invite('busy@example.test');
    }

    public function test_plan_seat_limit_counts_pending_invitations(): void
    {
        app(BillingService::class)->activate($this->company, Plan::where('name', 'starter_monthly')->firstOrFail()); // 3 users
        $this->agent();
        $this->invite('one@example.test');

        try {
            $this->invite('two@example.test');
            $this->fail('Expected the seat limit');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Your plan includes 3 team members and you have 2 plus 1 pending invitation', $e->getMessage());
        }

        // Re-sending an existing invitation doesn't need a new seat.
        $this->invite('one@example.test');
        $this->assertSame(1, TeamInvitation::count());
    }

    public function test_agents_only_see_the_inbox_side(): void
    {
        $agent = $this->agent();

        $this->actingAs($agent);
        $this->get(Chat::getUrl())->assertOk();
        $this->get(\App\Filament\Resources\Contacts\ContactResource::getUrl())->assertOk();
        $this->get(\App\Filament\Resources\Conversations\ConversationResource::getUrl())->assertOk();

        $this->get(Team::getUrl())->assertForbidden();
        $this->get(Billing::getUrl())->assertForbidden();
        $this->get(\App\Filament\Resources\ApiKeys\ApiKeyResource::getUrl())->assertForbidden();
        $this->get(\App\Filament\Resources\Campaigns\CampaignResource::getUrl())->assertForbidden();
        $this->get(\App\Filament\Resources\WhatsAppPhoneNumbers\WhatsAppPhoneNumberResource::getUrl())->assertForbidden();
        $this->get(route('whatsapp.connect'))->assertForbidden();

        $this->get('/admin')->assertOk()->assertDontSee('Connect WhatsApp')->assertDontSee('>Billing<', false);
    }

    public function test_admins_see_the_team_page_and_setup_areas(): void
    {
        $this->agent();

        $this->actingAs($this->admin)->get(Team::getUrl())->assertOk()->assertSee('Agent Otieno')->assertSee('Invite by email');
        $this->get('/admin')->assertOk()->assertSee('Connect WhatsApp');
    }

    public function test_admin_manages_roles_and_access_from_the_team_page(): void
    {
        $agent = $this->agent();

        Livewire::actingAs($this->admin)->test(Team::class)
            ->assertCanSeeTableRecords([$this->admin, $agent])
            ->callTableAction('role', $agent, ['role' => 'admin'])
            ->assertNotified();
        $this->assertSame('admin', $agent->fresh()->roleIn($this->company));

        Livewire::actingAs($this->admin)->test(Team::class)
            ->callTableAction('turnOff', $agent);
        $this->assertFalse($agent->fresh()->isActiveIn($this->company));

        // A turned-off member can't log in.
        auth()->logout();
        $this->post(route('login'), ['email' => $agent->email, 'password' => 'password-123'])
            ->assertRedirect(route('login'))->assertSessionHas('error');
        $this->assertGuest();

        Livewire::actingAs($this->admin)->test(Team::class)
            ->callTableAction('turnOn', $agent)
            ->callTableAction('remove', $agent);
        $this->assertFalse($agent->fresh()->belongsToCompany($this->company));
    }

    public function test_the_only_admin_cannot_be_demoted_or_removed(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("You can't change the role of the only admin");
        $this->team()->changeRole($this->company, $this->admin, 'member', $this->admin);
    }

    public function test_invite_from_the_team_page(): void
    {
        Livewire::actingAs($this->admin)->test(Team::class)
            ->callAction('invite', ['email' => 'Grace@Example.test', 'name' => 'Grace', 'role' => 'admin'])
            ->assertNotified('Invitation sent to grace@example.test')
            ->assertSee('grace@example.test');

        $invitation = TeamInvitation::firstOrFail();
        $this->assertSame('admin', $invitation->role);

        Livewire::actingAs($this->admin)->test(Team::class)
            ->call('revokeInvitation', $invitation->id);
        $this->assertSame(0, TeamInvitation::count());
    }

    public function test_each_reply_is_logged_with_who_sent_it(): void
    {
        $account = WhatsAppAccount::create(['company_id' => $this->company->id, 'business_account_id' => 'waba-1', 'name' => 'Mama Mboga', 'status' => 'connected', 'access_token' => 'tok']);
        $number = WhatsAppPhoneNumber::create(['company_id' => $this->company->id, 'whatsapp_account_id' => $account->id, 'phone_number_id' => 'pn-1', 'phone_number' => '+254 700 000000', 'status' => 'connected', 'is_default' => true]);
        $contact = Contact::create(['company_id' => $this->company->id, 'name' => 'Jane', 'phone' => '254711000001']);
        $conversation = Conversation::create(['company_id' => $this->company->id, 'whatsapp_phone_number_id' => $number->id, 'contact_id' => $contact->id, 'status' => 'open']);
        Message::create(['company_id' => $this->company->id, 'conversation_id' => $conversation->id, 'whatsapp_phone_number_id' => $number->id, 'contact_id' => $contact->id, 'direction' => 'inbound', 'type' => 'text', 'status' => 'delivered', 'body' => 'Is my order ready?']);

        $agent = $this->agent();
        Livewire::actingAs($agent)->test(Chat::class)
            ->call('selectConversation', $conversation->id)
            ->set('message', 'Yes, ready for pickup')
            ->call('sendMessage')
            ->assertSee('Agent Otieno ·');

        $reply = Message::withoutGlobalScopes()->where('direction', 'outbound')->firstOrFail();
        $this->assertSame($agent->id, $reply->sender_id);
        $this->assertSame(['type' => 'user', 'label' => 'Agent Otieno', 'user_id' => $agent->id, 'user_name' => 'Agent Otieno'], $reply->sentBy());

        // Team page counts it; Conversations shows the last replier.
        Livewire::actingAs($this->admin)->test(Team::class)->assertSee('Messages sent (30 days)');
        $this->assertSame([$agent->id => 1], $this->team()->replyCounts($this->company));
        $this->actingAs($this->admin)->get(\App\Filament\Resources\Conversations\ConversationResource::getUrl())->assertSee('Agent Otieno');

        // API sends are logged against the key, not a person.
        auth()->logout();
        app(CompanyContext::class)->forget();
        $key = app(ApiKeyService::class)->generate($this->company, $this->admin, 'Shop backend', ['*'])['plain_text_key'];
        $this->withToken($key)->postJson('/api/v1/messages/send', ['to' => '254711000001', 'message' => 'Order #12 shipped'])
            ->assertStatus(202)
            ->assertJsonPath('data.sent_by.type', 'api')
            ->assertJsonPath('data.sent_by.label', 'API · Shop backend');

        $apiMessage = Message::withoutGlobalScopes()->where('body', 'Order #12 shipped')->firstOrFail();
        $this->assertNull($apiMessage->sender_id);
    }

    public function test_team_is_easy_to_find_for_admins(): void
    {
        $this->actingAs($this->admin)->get('/admin')->assertOk()
            ->assertSee('Team & invitations')
            ->assertSee(Team::getUrl(), false);

        Livewire::actingAs($this->admin)->test(\App\Filament\Widgets\GettingStartedWidget::class)
            ->assertSee('Invite your team')
            ->assertSee('Invite people');
    }

    public function test_account_owners_attached_as_member_still_manage_the_company(): void
    {
        $owner = User::factory()->create(['is_superadmin' => true]);
        $company = Company::create(['name' => 'Legacy', 'status' => 'active']);
        $owner->attachToCompany($company, 'member');

        $this->actingAs($owner)->get(Team::getUrl())->assertOk();
    }
}
