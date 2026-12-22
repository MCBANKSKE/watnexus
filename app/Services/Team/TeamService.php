<?php

namespace App\Services\Team;

use App\Models\Company;
use App\Models\Message;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Notifications\TeamInvitationNotification;
use App\Services\Billing\BillingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Company team members: invitations, direct accounts, roles and access.
 *
 * Roles live on the company_user pivot:
 *  - admin  — everything, including team, billing, WhatsApp setup and API keys
 *  - member — shown as "Agent": inbox, conversations and contacts only
 */
class TeamService
{
    public const ROLES = ['admin' => 'Admin', 'member' => 'Agent'];

    public const INVITATION_DAYS = 7;

    /* ---------------------------------------------------------------
     | Seats
     * ------------------------------------------------------------- */

    /** Members plus pending invitations, against the plan's users limit. */
    public function seats(Company $company): array
    {
        $limit = app(BillingService::class)->usage($company)['users']['limit'];
        $members = $company->users()->count();
        $pending = TeamInvitation::query()->where('company_id', $company->id)->pending()->count();

        return [
            'limit' => $limit,
            'members' => $members,
            'pending' => $pending,
            'left' => $limit === null ? null : max(0, $limit - $members - $pending),
        ];
    }

    public function ensureSeat(Company $company): void
    {
        $seats = $this->seats($company);

        if ($seats['left'] === 0) {
            throw new RuntimeException(sprintf(
                'Your plan includes %d team %s and you have %d%s. Upgrade under Billing, or remove someone first.',
                $seats['limit'],
                Str::plural('member', $seats['limit']),
                $seats['members'],
                $seats['pending'] ? " plus {$seats['pending']} pending ".Str::plural('invitation', $seats['pending']) : '',
            ));
        }
    }

    /* ---------------------------------------------------------------
     | Adding people
     * ------------------------------------------------------------- */

    /** @return array{0: TeamInvitation, 1: string} the invitation and its one-time token */
    public function invite(Company $company, string $email, string $role, ?User $by = null, ?string $name = null): array
    {
        $email = Str::lower(trim($email));
        $this->ensureRole($role);
        $this->ensureCanJoin($company, $email);

        // Re-inviting the same address replaces the old (or expired) link.
        $existing = TeamInvitation::query()->where('company_id', $company->id)->where('email', $email)->whereNull('accepted_at')->first();

        if (! $existing?->isPending()) {
            $this->ensureSeat($company);
        }

        $token = Str::random(48);
        $invitation = $existing ?? new TeamInvitation(['company_id' => $company->id, 'email' => $email]);
        $invitation->fill([
            'name' => $name ?: $invitation->name,
            'role' => $role,
            'token_hash' => hash('sha256', $token),
            'invited_by' => $by?->id,
            'expires_at' => now()->addDays(self::INVITATION_DAYS),
        ])->save();

        try {
            Notification::route('mail', $email)->notify(new TeamInvitationNotification($invitation->fresh(['company', 'inviter']), $token));
        } catch (\Throwable $e) {
            // The invitation is saved and its link is shown to the admin, so a mail problem must not fail it.
            report($e);
        }

        return [$invitation, $token];
    }

    public function resend(TeamInvitation $invitation, ?User $by = null): void
    {
        $this->invite($invitation->company, $invitation->email, $invitation->role, $by ?? $invitation->inviter, $invitation->name);
    }

    public function revoke(TeamInvitation $invitation): void
    {
        $invitation->delete();
    }

    /** Create a login for someone directly (no email needed). */
    public function addMember(Company $company, string $name, string $email, string $password, string $role): User
    {
        $email = Str::lower(trim($email));
        $this->ensureRole($role);

        if (User::query()->where('email', $email)->exists()) {
            throw new RuntimeException('Someone already has a WatNexus account with this email. Send them an invitation instead.');
        }

        $this->ensureSeat($company);

        return DB::transaction(function () use ($company, $name, $email, $password, $role) {
            $user = User::create(['name' => $name, 'email' => $email, 'password' => $password]);
            // The admin vouches for the address; no verification email needed.
            $user->forceFill(['email_verified_at' => now(), 'is_superadmin' => false])->save();
            $user->attachToCompany($company, $role);

            return $user;
        });
    }

    /** Join the invitation's company as $user (an existing or just-created account). */
    public function accept(TeamInvitation $invitation, User $user): void
    {
        if (! $invitation->isPending()) {
            throw new RuntimeException('This invitation has expired or was already used. Ask your admin to send a new one.');
        }

        if (Str::lower($user->email) !== Str::lower($invitation->email)) {
            throw new RuntimeException("This invitation was sent to {$invitation->email}. Log in with that email to accept it.");
        }

        $company = $invitation->company;
        $this->ensureCanJoin($company, $user->email);

        DB::transaction(function () use ($invitation, $user, $company) {
            $user->attachToCompany($company, $invitation->role);
            $user->forceFill([
                'email_verified_at' => $user->email_verified_at ?? now(),
                'is_superadmin' => $invitation->role === 'admin',
            ])->save();

            if ($user->hasRole('pending_company_setup')) {
                $user->removeRole('pending_company_setup');
            }

            $invitation->update(['accepted_at' => now(), 'accepted_user_id' => $user->id]);
        });
    }

    /* ---------------------------------------------------------------
     | Managing members
     * ------------------------------------------------------------- */

    public function changeRole(Company $company, User $member, string $role, User $actor): void
    {
        $this->ensureRole($role);

        if ($role !== 'admin') {
            $this->ensureNotLastAdmin($company, $member, 'change the role of');
        }

        $member->updateCompanyRole($company, $role);
        $member->forceFill(['is_superadmin' => $role === 'admin'])->save();
    }

    public function setActive(Company $company, User $member, bool $active, User $actor): void
    {
        if (! $active) {
            if ($member->is($actor)) {
                throw new RuntimeException('You can\'t turn off your own access.');
            }
            $this->ensureNotLastAdmin($company, $member, 'turn off');
        }

        $company->users()->updateExistingPivot($member->id, ['is_active' => $active]);
    }

    /** Remove from the team. Their account and the messages they sent stay. */
    public function remove(Company $company, User $member, User $actor): void
    {
        if ($member->is($actor)) {
            throw new RuntimeException('You can\'t remove yourself.');
        }

        $this->ensureNotLastAdmin($company, $member, 'remove');
        $company->users()->detach($member->id);
        $member->forceFill(['is_superadmin' => false])->save();
    }

    /** Messages each member sent in the last $days days: user id => count. */
    public function replyCounts(Company $company, int $days = 30): array
    {
        return Message::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('direction', 'outbound')
            ->whereNotNull('sender_id')
            ->where('created_at', '>=', now()->subDays($days))
            ->groupBy('sender_id')
            ->selectRaw('sender_id, count(*) as total')
            ->pluck('total', 'sender_id')
            ->map(fn ($n) => (int) $n)
            ->all();
    }

    /* ---------------------------------------------------------------
     | Rules
     * ------------------------------------------------------------- */

    protected function ensureRole(string $role): void
    {
        if (! array_key_exists($role, self::ROLES)) {
            throw new RuntimeException('Choose Admin or Agent.');
        }
    }

    /** A person can be in one company at a time. */
    protected function ensureCanJoin(Company $company, string $email): void
    {
        $user = User::query()->where('email', $email)->first();

        if (! $user) {
            return;
        }

        if ($user->isSuperAdmin()) {
            throw new RuntimeException('This email belongs to a platform administrator.');
        }

        if ($user->belongsToCompany($company)) {
            throw new RuntimeException("{$email} is already in your team.");
        }

        if ($user->companies()->exists()) {
            throw new RuntimeException("{$email} already belongs to another company on WatNexus. They need to use a different email address.");
        }
    }

    protected function ensureNotLastAdmin(Company $company, User $member, string $verb): void
    {
        if ($member->roleIn($company) !== 'admin') {
            return;
        }

        $admins = $company->users()->wherePivot('role', 'admin')->wherePivot('is_active', true)->count();

        if ($admins <= 1) {
            throw new RuntimeException("You can't {$verb} the only admin. Make someone else an admin first.");
        }
    }
}
