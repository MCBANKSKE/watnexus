@extends('layouts.site')

@section('title', 'Join your team — WatNexus')
@section('robots', 'noindex, nofollow')
@section('description', 'Accept your invitation to WatNexus.')

@section('content')
<section class="auth-shell">
    <div class="wrap">
        <div class="auth-card panel">
            <div class="auth-card__icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg></div>

            @if ($problem)
                <h1>Invitation unavailable</h1>
                <div class="alert alert--error">{{ $problem }}</div>
                <p class="auth-card__footer"><a class="text-link" href="{{ route('login') }}">Go to login</a></p>
            @else
                @php($role = \App\Services\Team\TeamService::ROLES[$invitation->role] ?? 'Agent')
                <h1>Join {{ $invitation->company->name }}</h1>
                <p class="lead">
                    {{ $invitation->inviter?->name ? $invitation->inviter->name.' invited you' : 'You have been invited' }}
                    to reply to customers on WhatsApp as <strong>{{ $role }}</strong>.
                </p>

                @if (session('error'))
                    <div class="alert alert--error">{{ session('error') }}</div>
                @endif

                @if ($mode === 'register')
                    <form method="POST" action="{{ route('team.invitations.accept', $token) }}" class="form">
                        @csrf
                        <div class="field">
                            <label for="email">Email</label>
                            <div class="input-wrap">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 4h16v16H4z"/><path d="m4 6 8 7 8-7"/></svg>
                                <input id="email" class="input" type="email" value="{{ $invitation->email }}" disabled>
                            </div>
                        </div>
                        <div class="field">
                            <label for="name">Your name</label>
                            <div class="input-wrap">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="8" r="4"/><path d="M4 21v-1a8 8 0 0 1 16 0v1"/></svg>
                                <input id="name" class="input @error('name') is-invalid @enderror" name="name" type="text" value="{{ old('name', $invitation->name) }}" required autofocus autocomplete="name">
                            </div>
                            @error('name')<div class="field-error">{{ $message }}</div>@enderror
                        </div>
                        @include('partials.password-field', ['name' => 'password', 'label' => 'Choose a password', 'autocomplete' => 'new-password'])
                        @include('partials.password-field', ['name' => 'password_confirmation', 'label' => 'Confirm password', 'autocomplete' => 'new-password'])
                        <button type="submit" class="btn btn--primary btn--lg btn--block">Join {{ $invitation->company->name }}</button>
                    </form>
                @elseif ($mode === 'join')
                    <form method="POST" action="{{ route('team.invitations.accept', $token) }}" class="form">
                        @csrf
                        <button type="submit" class="btn btn--primary btn--lg btn--block">Join as {{ auth()->user()->name }}</button>
                    </form>
                @elseif ($mode === 'login')
                    <p>You already have an account with <strong>{{ $invitation->email }}</strong>. Log in to accept.</p>
                    <a class="btn btn--primary btn--lg btn--block" href="{{ route('login') }}">Log in to accept</a>
                @elseif ($mode === 'wrong-account')
                    <div class="alert alert--error">This invitation is for {{ $invitation->email }}, but you're logged in as {{ auth()->user()->email }}.</div>
                    <form method="POST" action="{{ route('logout') }}" class="form">
                        @csrf
                        <button type="submit" class="btn btn--primary btn--lg btn--block">Log out and switch account</button>
                    </form>
                @endif
            @endif
        </div>
        @include('partials.auth-points')
    </div>
</section>
@endsection
