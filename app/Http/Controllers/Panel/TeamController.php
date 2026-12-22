<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Message;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Services\Team\TeamService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use RuntimeException;

/** Company admins invite teammates, create logins, set roles, turn access off and see who has been replying. */
class TeamController extends Controller
{
    public function __construct(protected TeamService $team) {}

    public function index(Request $request)
    {
        $company = $request->attributes->get('company');
        $replies = $this->team->replyCounts($company);

        $members = User::query()
            ->join('company_user', 'company_user.user_id', '=', 'users.id')
            ->where('company_user.company_id', $company->id)
            ->select('users.id', 'users.name', 'users.email', 'company_user.role as team_role', 'company_user.is_active as team_active', 'company_user.created_at as joined_at')
            ->addSelect(['last_reply_at' => Message::withoutGlobalScopes()->selectRaw('max(created_at)')
                ->whereColumn('sender_id', 'users.id')->where('company_id', $company->id)->where('direction', 'outbound')])
            ->orderBy('joined_at')->get()
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role' => $u->team_role,
                'active' => (bool) $u->team_active,
                'replies' => (int) ($replies[$u->id] ?? 0),
                'last_reply_at' => $u->last_reply_at ? \Illuminate\Support\Carbon::parse($u->last_reply_at)->toIso8601String() : null,
                'joined_at' => $u->joined_at ? \Illuminate\Support\Carbon::parse($u->joined_at)->toIso8601String() : null,
                'me' => $u->id === $request->user()->id,
            ]);

        return Inertia::render('Team', [
            'members' => $members,
            'seats' => $this->team->seats($company),
            'invitations' => TeamInvitation::query()->where('company_id', $company->id)->whereNull('accepted_at')->with('inviter:id,name')->latest()->get()
                ->map(fn (TeamInvitation $i) => [
                    'id' => $i->id,
                    'email' => $i->email,
                    'name' => $i->name,
                    'role' => TeamService::ROLES[$i->role] ?? 'Agent',
                    'invited' => $i->updated_at?->toIso8601String(),
                    'inviter' => $i->inviter?->name,
                    'pending' => $i->isPending(),
                    'expires_at' => $i->expires_at?->toIso8601String(),
                ]),
            'inviteDays' => TeamService::INVITATION_DAYS,
        ]);
    }

    public function invite(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'name' => ['nullable', 'string', 'max:255'],
            'role' => ['required', Rule::in(array_keys(TeamService::ROLES))],
        ]);

        try {
            [$invitation, $token] = $this->team->invite($request->attributes->get('company'), $data['email'], $data['role'], $request->user(), $data['name'] ?? null);
        } catch (RuntimeException $e) {
            return back()->with('error', 'Invitation not sent: '.$e->getMessage());
        }

        return back()->with('success', "Invitation sent to {$invitation->email}. If the email doesn't arrive, send them this link yourself: ".route('team.invitations.show', $token));
    }

    public function resend(Request $request, int $invitation)
    {
        $inv = $this->own($request, $invitation);

        try {
            [, $token] = $this->team->invite($inv->company, $inv->email, $inv->role, $request->user(), $inv->name);
        } catch (RuntimeException $e) {
            return back()->with('error', 'Invitation not sent: '.$e->getMessage());
        }

        return back()->with('success', "Invitation sent again to {$inv->email}. Link: ".route('team.invitations.show', $token));
    }

    public function revoke(Request $request, int $invitation)
    {
        $inv = $this->own($request, $invitation);
        $this->team->revoke($inv);

        return back()->with('success', "Invitation to {$inv->email} cancelled");
    }

    public function add(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', Password::min(8)],
            'role' => ['required', Rule::in(array_keys(TeamService::ROLES))],
        ]);

        return $this->attempt(fn () => $this->team->addMember($request->attributes->get('company'), $data['name'], $data['email'], $data['password'], $data['role']),
            "{$data['name']} can now log in with {$data['email']}.");
    }

    public function update(Request $request, User $user)
    {
        $company = $request->attributes->get('company');
        abort_unless($company->users()->whereKey($user->id)->exists(), 404);
        $data = $request->validate(['role' => ['sometimes', Rule::in(array_keys(TeamService::ROLES))], 'active' => ['sometimes', 'boolean']]);

        if (array_key_exists('role', $data)) {
            return $this->attempt(fn () => $this->team->changeRole($company, $user, $data['role'], $request->user()), "{$user->name} is now ".TeamService::ROLES[$data['role']].'.');
        }

        $on = (bool) ($data['active'] ?? true);

        return $this->attempt(fn () => $this->team->setActive($company, $user, $on, $request->user()), $on ? "{$user->name} can log in again." : "{$user->name}'s access is turned off.");
    }

    public function destroy(Request $request, User $user)
    {
        $company = $request->attributes->get('company');
        abort_unless($company->users()->whereKey($user->id)->exists(), 404);

        return $this->attempt(fn () => $this->team->remove($company, $user, $request->user()), "{$user->name} was removed from the team.");
    }

    protected function own(Request $request, int $id): TeamInvitation
    {
        return TeamInvitation::query()->where('company_id', $request->attributes->get('company')->id)->findOrFail($id);
    }

    protected function attempt(callable $callback, string $success)
    {
        try {
            $callback();
        } catch (RuntimeException $e) {
            return back()->with('error', 'Not done: '.$e->getMessage());
        }

        return back()->with('success', $success);
    }
}
