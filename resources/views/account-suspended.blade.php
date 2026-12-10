@extends('layouts.site')

@section('title', 'Account suspended — WatNexus')
@section('robots', 'noindex, nofollow')

@section('content')
<section class="auth-shell">
    <div class="wrap">
        <div class="auth-card panel">
            <div class="auth-card__icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="10"/><path d="M4.9 4.9l14.2 14.2"/></svg></div>
            <h1>Account suspended</h1>
            <p class="lead">Access to <strong>{{ $company?->name ?? 'your company' }}</strong> has been suspended, so the dashboard, campaigns and API are paused. Your data has not been deleted.</p>
            <p class="lead">Please <a class="text-link" href="{{ route('contact') }}">contact support</a> to restore access.</p>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="btn btn--ghost btn--block">Log out</button>
            </form>
        </div>
    </div>
</section>
@endsection
