@extends('layouts.site')

@section('title', 'Log in — WatNexus')
@section('description', 'Log in to WatNexus to manage your WhatsApp Business numbers, campaigns, templates and customer chats.')
@section('keywords', 'WatNexus login, WhatsApp Business dashboard login, WhatsApp team inbox login')

@section('content')
<section class="auth-shell">
    <div class="wrap">
        <div class="auth-card panel">
            <div class="auth-card__icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4M10 17l5-5-5-5M15 12H3"/></svg></div>
            <h1>Welcome back</h1>
            <p class="lead">Log in to manage your WhatsApp numbers, campaigns and API keys.</p>

            @if (session('status'))
                <div class="alert alert--success">{{ session('status') }}</div>
            @endif
            @if (session('error'))
                <div class="alert alert--error">{{ session('error') }}</div>
            @endif

            <form method="POST" action="{{ route('login') }}" class="form">
                @csrf
                @include('partials.email-field', ['autofocus' => true])
                @include('partials.password-field', ['name' => 'password', 'label' => 'Password', 'autocomplete' => 'current-password'])

                <div class="form-row">
                    <span></span>
                    @if (Route::has('password.request'))
                        <a class="text-link" href="{{ route('password.request') }}">Forgot password?</a>
                    @endif
                </div>

                <button type="submit" class="btn btn--primary btn--lg btn--block">Log in</button>
            </form>

            <p class="auth-card__footer">New to WatNexus? <a class="text-link" href="{{ route('register') }}">Create an account</a></p>
        </div>
        @include('partials.auth-points')
    </div>
</section>
@endsection
