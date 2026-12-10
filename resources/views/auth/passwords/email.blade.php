@extends('layouts.site')

@section('title', 'Reset your password — WatNexus')
@section('robots', 'noindex, nofollow')

@section('content')
<section class="auth-shell">
    <div class="wrap">
        <div class="auth-card panel">
            <div class="auth-card__icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="8" cy="15" r="4"/><path d="m10.85 12.15 8.15-8.15M18 5l2 2M15 8l2 2"/></svg></div>
            <h1>Reset your password</h1>
            <p class="lead">Enter your account email and we'll send you a link to choose a new password.</p>

            @if (session('status'))
                <div class="alert alert--success">{{ session('status') }}</div>
            @endif

            <form method="POST" action="{{ route('password.email') }}" class="form">
                @csrf
                @include('partials.email-field', ['autofocus' => true])
                <button type="submit" class="btn btn--primary btn--lg btn--block">Send reset link</button>
            </form>

            <p class="auth-card__footer"><a class="text-link" href="{{ route('login') }}">← Back to log in</a></p>
        </div>
    </div>
</section>
@endsection
