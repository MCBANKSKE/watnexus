@extends('layouts.site')

@section('title', 'Access turned off — WatNexus')
@section('robots', 'noindex, nofollow')

@section('content')
<section class="auth-shell">
    <div class="wrap">
        <div class="auth-card panel">
            <h1>Your access is turned off</h1>
            <p class="lead">An admin at {{ $company ?? 'your company' }} has turned off your access to WatNexus. Ask them to turn it back on under Team.</p>
            <form method="POST" action="{{ route('logout') }}" class="form">
                @csrf
                <button type="submit" class="btn btn--primary btn--lg btn--block">Log out</button>
            </form>
        </div>
    </div>
</section>
@endsection
