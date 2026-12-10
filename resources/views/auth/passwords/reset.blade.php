@extends('layouts.site')

@section('title', 'Choose a new password — WatNexus')
@section('robots', 'noindex, nofollow')

@section('content')
<section class="auth-shell">
    <div class="wrap">
        <div class="auth-card panel">
            <div class="auth-card__icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><rect x="4" y="11" width="16" height="9" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg></div>
            <h1>Choose a new password</h1>
            <p class="lead">Use at least 8 characters. You'll be able to log in straight away.</p>

            <form method="POST" action="{{ route('password.update') }}" class="form">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                @include('partials.email-field', ['value' => $email ?? old('email')])
                @include('partials.password-field', ['name' => 'password', 'label' => 'New password', 'autocomplete' => 'new-password', 'minlength' => 8])
                @include('partials.password-field', ['name' => 'password_confirmation', 'label' => 'Confirm new password', 'autocomplete' => 'new-password', 'minlength' => 8])
                <button type="submit" class="btn btn--primary btn--lg btn--block">Update password</button>
            </form>

            <p class="auth-card__footer"><a class="text-link" href="{{ route('login') }}">← Back to log in</a></p>
        </div>
    </div>
</section>
@endsection
