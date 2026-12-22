@extends('layouts.site')

@section('title', 'Verify your email — WatNexus')
@section('robots', 'noindex, nofollow')

@section('content')
<section class="auth-shell">
    <div class="wrap">
        <div class="auth-card panel">
            <div class="auth-card__icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg></div>
            <h1>Check your inbox</h1>
            <p class="lead">We sent a verification link to <strong>{{ auth()->user()?->email }}</strong>. Click it to open your dashboard.</p>

            @if (session('status') === 'verification-link-sent')
                <div class="alert alert--success">A new verification link has been sent to your email address.</div>
            @elseif (session('status') === 'verification-link-failed')
                <div class="alert alert--error">Your account is ready, but we couldn't send the verification email right now. Try "Resend verification email" in a few minutes, or contact support.</div>
            @endif

            <div class="auth-card__actions">
                <form method="POST" action="{{ route('verification.send') }}">
                    @csrf
                    <button type="submit" class="btn btn--primary btn--lg btn--block">Resend verification email</button>
                </form>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="btn btn--ghost btn--block">Log out</button>
                </form>
            </div>

            <p class="auth-card__footer">Can't find it? Check your spam folder or <a class="text-link" href="{{ route('docs.show', 'getting-started') }}">read the setup guide</a>.</p>
        </div>
    </div>
</section>
@endsection
