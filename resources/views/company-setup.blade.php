@extends('layouts.site')

@section('title', 'Set up your company — WatNexus')
@section('robots', 'noindex, nofollow')

@php
    $text = function (string $name, string $label, string $placeholder = "", bool $required = false, string $type = "text", string $span = "") {
        return compact('name', 'label', 'placeholder', 'required', 'type', 'span');
    };
    $fields = [
        $text('name', 'Company name', 'e.g. Acme Traders Ltd', true),
        $text('email', 'Company email', 'info@company.com', true, 'email'),
        $text('phone', 'Phone', '+254 700 000 000', false, 'tel'),
        $text('website', 'Website', 'https://www.company.com', false, 'url'),
        $text('registration_number', 'Registration number', 'e.g. BN-12345678'),
        $text('tax_number', 'Tax number', 'e.g. A001234567P'),
    ];
@endphp

@section('content')
<section class="auth-shell">
    <div class="wrap">
        <div class="setup panel">
            <aside class="setup__aside">
                <div>
                    <h1>Welcome aboard, {{ \Illuminate\Support\Str::before(auth()->user()->name, ' ') }}</h1>
                    <p style="margin-top:10px">Tell us about your business. Next, you'll connect your WhatsApp number from the dashboard.</p>
                </div>
                <ol class="setup__steps">
                    <li><i>✓</i><span><b>Create account</b>Done</span></li>
                    <li class="is-current"><i>2</i><span><b>Company details</b>You are here</span></li>
                    <li><i>3</i><span><b>Connect WhatsApp</b>Continue with Facebook or scan a QR code</span></li>
                </ol>
            </aside>

            <div class="setup__main">
                <h2>Company details</h2>
                <p>You can change these later. Only the name and email are required.</p>

                @if ($errors->any())
                    <div class="alert alert--error">Please fix the highlighted fields and try again.</div>
                @endif
                @if (session('error'))
                    <div class="alert alert--error">{{ session('error') }}</div>
                @endif

                <form method="POST" action="{{ route('company.setup.store') }}" enctype="multipart/form-data" class="form">
                    @csrf
                    <div class="form-grid">
                        @foreach ($fields as $field)
                            <div class="field">
                                <label for="{{ $field['name'] }}">{{ $field['label'] }} @unless ($field['required'])<span class="optional">(optional)</span>@endunless</label>
                                <input id="{{ $field['name'] }}" class="input @error($field['name']) is-invalid @enderror" type="{{ $field['type'] }}" name="{{ $field['name'] }}"
                                       value="{{ old($field['name'], $field['name'] === 'email' ? $user->email : '') }}"
                                       placeholder="{{ $field['placeholder'] }}" @if ($field['required']) required @endif>
                                @error($field['name'])<div class="field-error">{{ $message }}</div>@enderror
                            </div>
                        @endforeach

                        <div class="field">
                            <label for="country_id">Country <span class="optional">(optional)</span></label>
                            <select id="country_id" name="country_id" class="input @error('country_id') is-invalid @enderror">
                                <option value="">Select country</option>
                                @foreach ($countries as $country)
                                    <option value="{{ $country->id }}" @selected(old('country_id') == $country->id)>{{ $country->name }}</option>
                                @endforeach
                            </select>
                            @error('country_id')<div class="field-error">{{ $message }}</div>@enderror
                        </div>

                        <div class="field">
                            <label for="timezone">Time zone</label>
                            <select id="timezone" name="timezone" class="input @error('timezone') is-invalid @enderror">
                                @foreach (timezone_identifiers_list() as $tz)
                                    <option value="{{ $tz }}" @selected(old('timezone', config('app.timezone') === 'UTC' ? 'Africa/Nairobi' : config('app.timezone')) === $tz)>{{ str_replace('_', ' ', $tz) }}</option>
                                @endforeach
                            </select>
                            <div class="field-hint">Used for scheduled campaigns.</div>
                            @error('timezone')<div class="field-error">{{ $message }}</div>@enderror
                        </div>

                        <div class="field span-2">
                            <label for="address">Business address <span class="optional">(optional)</span></label>
                            <textarea id="address" name="address" rows="2" class="input @error('address') is-invalid @enderror" placeholder="123 Business Street, City">{{ old('address') }}</textarea>
                            @error('address')<div class="field-error">{{ $message }}</div>@enderror
                        </div>

                        <div class="field span-2">
                            <label for="logo_path">Company logo <span class="optional">(optional)</span></label>
                            <label class="dropzone" data-dropzone>
                                <span class="dropzone__preview"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="8.5" cy="9.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg></span>
                                <span class="dropzone__text"><b>Upload your logo</b><small>PNG or JPG, up to 2 MB — drag a file here or click to browse</small></span>
                                <input id="logo_path" name="logo_path" type="file" accept="image/*">
                            </label>
                            @error('logo_path')<div class="field-error">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="setup__actions">
                        <button type="submit" class="btn btn--primary btn--lg">Finish setup →</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</section>
@endsection
