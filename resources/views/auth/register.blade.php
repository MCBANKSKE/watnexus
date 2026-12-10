@extends('layouts.site')

@section('title', 'Start your free trial — WhatsApp Business API | WatNexus')
@section('description', 'Create a free WatNexus account and connect your WhatsApp Business number in minutes. Bulk campaigns, OTP API and a shared team inbox.')
@section('keywords', 'WhatsApp Business API free trial, sign up WhatsApp Business API, WhatsApp API account Kenya, bulk WhatsApp free trial')

@section('content')
<section class="auth-shell">
    <div class="wrap">
        <div class="auth-card panel">
            <div class="auth-card__icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="8" r="4"/><path d="M4 21v-1a8 8 0 0 1 16 0v1"/></svg></div>
            <h1>Create your account</h1>
            <p class="lead">Step 1 of 2 — next you'll add your company details and connect WhatsApp.</p>

            <form method="POST" action="{{ route('register') }}" class="form">
                @csrf
                <div class="field">
                    <label for="name">Your name</label>
                    <div class="input-wrap">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="8" r="4"/><path d="M4 21v-1a8 8 0 0 1 16 0v1"/></svg>
                        <input id="name" class="input @error('name') is-invalid @enderror" type="text" name="name" value="{{ old('name') }}" placeholder="Jane Wanjiku" required autofocus autocomplete="name">
                    </div>
                    @error('name')<div class="field-error">{{ $message }}</div>@enderror
                </div>
                @include('partials.email-field')
                @include('partials.password-field', ['name' => 'password', 'label' => 'Password', 'autocomplete' => 'new-password', 'minlength' => 8])
                @include('partials.password-field', ['name' => 'password_confirmation', 'label' => 'Confirm password', 'autocomplete' => 'new-password', 'minlength' => 8])
                <p class="field-hint" style="margin-top:-6px">At least 8 characters.</p>

                <button type="submit" class="btn btn--primary btn--lg btn--block">Create account</button>
            </form>

            <p class="auth-card__footer">Already have an account? <a class="text-link" href="{{ route('login') }}">Log in</a></p>
        </div>
        @include('partials.auth-points')
    </div>
</section>
@endsection
