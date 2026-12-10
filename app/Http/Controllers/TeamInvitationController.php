<?php

namespace App\Http\Controllers;

use App\Models\TeamInvitation;
use App\Models\User;
use App\Services\Team\TeamService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

/**
 * The page behind the "Accept invitation" email link.
 *
 *  - New email: choose a name and password, then straight into the inbox.
 *  - Existing account: log in with that email, then join.
 */
class TeamInvitationController extends Controller
{
    public function show(string $token)
    {
        $invitation = TeamInvitation::findByToken($token);

        return view('team.accept', $this->state($invitation, $token));
    }

    public function accept(Request $request, string $token, TeamService $team)
    {
        $invitation = TeamInvitation::findByToken($token);
        $state = $this->state($invitation, $token);

        if ($state['problem']) {
            return back()->with('error', $state['problem']);
        }

        try {
            if ($state['mode'] === 'join') {
                $team->accept($invitation, $request->user());
            } elseif ($state['mode'] === 'register') {
                $data = $request->validate([
                    'name' => ['required', 'string', 'max:255'],
                    'password' => ['required', 'confirmed', Password::min(8)],
                ]);

                $user = DB::transaction(function () use ($invitation, $data, $team) {
                    $user = User::create(['name' => $data['name'], 'email' => $invitation->email, 'password' => $data['password']]);
                    $team->accept($invitation, $user);

                    return $user;
                });

                Auth::login($user);
                $request->session()->regenerate();
            } else {
                return redirect()->route('team.invitations.show', $token);
            }
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect('/admin')->with('status', 'Welcome to '.$invitation->company->name.'!');
    }

    /**
     * @return array{invitation: ?TeamInvitation, token: string, mode: ?string, problem: ?string}
     */
    protected function state(?TeamInvitation $invitation, string $token): array
    {
        $user = Auth::user();
        $mode = null;
        $problem = null;

        if (! $invitation || $invitation->accepted_at) {
            $problem = 'This invitation link is no longer valid. It may have been used already or replaced by a newer one.';
        } elseif (! $invitation->isPending()) {
            $problem = 'This invitation has expired. Ask your admin to send you a new one.';
        } elseif ($user && strcasecmp($user->email, $invitation->email) !== 0) {
            $mode = 'wrong-account';
        } elseif ($user) {
            $mode = 'join';
        } elseif (User::query()->where('email', $invitation->email)->exists()) {
            $mode = 'login';
            session()->put('url.intended', route('team.invitations.show', $token));
        } else {
            $mode = 'register';
        }

        return compact('invitation', 'token', 'mode', 'problem');
    }
}
