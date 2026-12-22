<?php

namespace Tests\Feature;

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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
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
        $this->get('/admin/chat')->assertOk();
        $this->get('/admin/contacts')->assertOk();
        $this->get('/admin/history')->assertOk();

        foreach (['/admin/team', '/admin/billing', '/admin/api-keys', '/admin/campaigns', '/admin/phone-numbers', '/admin/templates', '/admin/whatsapp-accounts'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->get(route('whatsapp.connect'))->assertForbidden();

        $this->get('/admin')->assertOk()->assertInertia(fn ($page) => $page->where('auth.can_manage', false)->where('steps', null));
    }

    public function test_admins_see_the_team_page_and_setup_areas(): void
    {
        $this->agent();

        $this->actingAs($this->admin)->get('/admin/team')->assertOk()
            ->assertInertia(fn ($page) => $page->component('Team')->where('members', fn ($m) => collect($m)->pluck('name')->contains('Agent Otieno')));
        $this->get('/admin')->assertOk()->assertInertia(fn ($page) => $page->where('auth.can_manage', true));
    }

    public function test_admin_manages_roles_and_access_from_the_team_page(): void
    {
        $agent = $this->agent();

        $this->actingAs($this->admin)->patch("/admin/team/{$agent->id}", ['role' => 'admin'])->assertSessionHas('success');
        $this->assertSame('admin', $agent->fresh()->roleIn($this->company));

        $this->actingAs($this->admin)->patch("/admin/team/{$agent->id}", ['active' => false]);
        $this->assertFalse($agent->fresh()->isActiveIn($this->company));

        // A turned-off member can't log in.
        auth()->logout();
        $this->post(route('login'), ['email' => $agent->email, 'password' => 'password-123'])
            ->assertRedirect(route('login'))->assertSessionHas('error');
        $this->assertGuest();

        $this->actingAs($this->admin)->patch("/admin/team/{$agent->id}", ['active' => true]);
        $this->actingAs($this->admin)->delete("/admin/team/{$agent->id}");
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
        $this->actingAs($this->admin)->post('/admin/team/invitations', ['email' => 'Grace@Example.test', 'name' => 'Grace', 'role' => 'admin'])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'grace@example.test'));

        $invitation = TeamInvitation::firstOrFail();
        $this->assertSame('admin', $invitation->role);
        $this->actingAs($this->admin)->get('/admin/team')->assertInertia(fn ($page) => $page->where('invitations.0.email', 'grace@example.test'));

        $this->actingAs($this->admin)->delete("/admin/team/invitations/{$invitation->id}");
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
        $this->actingAs($agent)->postJson("/admin/chat/conversations/{$conversation->id}/messages", ['body' => 'Yes, ready for pickup'])
            ->assertCreated()->assertJsonPath('data.sent_by.label', 'Agent Otieno');

        $reply = Message::withoutGlobalScopes()->where('direction', 'outbound')->firstOrFail();
        $this->assertSame($agent->id, $reply->sender_id);
        $this->assertSame(['type' => 'user', 'label' => 'Agent Otieno', 'user_id' => $agent->id, 'user_name' => 'Agent Otieno'], $reply->sentBy());

        // Team page counts it; Conversations shows the last replier.
        $this->assertSame([$agent->id => 1], $this->team()->replyCounts($this->company));
        $this->flushSession();
        $this->actingAs($this->admin)->get('/admin/history')->assertInertia(fn ($page) => $page->where('conversations.data.0.last_replied_by', 'Agent Otieno'));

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
            ->assertInertia(fn ($page) => $page->where('steps', fn ($steps) => collect($steps)->contains(fn ($s) => $s['title'] === 'Invite your team' && $s['action'] === 'Invite people')));
    }

    public function test_account_owners_attached_as_member_still_manage_the_company(): void
    {
        $owner = User::factory()->create(['is_superadmin' => true]);
        $company = Company::create(['name' => 'Legacy', 'status' => 'active']);
        $owner->attachToCompany($company, 'member');

        $this->actingAs($owner)->get('/admin/team')->assertOk();
    }
}
