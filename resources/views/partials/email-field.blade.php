{{-- Email input. Params: $value, $autofocus --}}
<div class="field">
    <label for="email">Email address</label>
    <div class="input-wrap">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
        <input id="email" class="input @error('email') is-invalid @enderror" type="email" name="email" value="{{ $value ?? old('email') }}" placeholder="you@company.com" required autocomplete="email" @if (! empty($autofocus)) autofocus @endif>
    </div>
    @error('email')<div class="field-error">{{ $message }}</div>@enderror
</div>
