{{-- Password input with show/hide toggle. Params: $name, $label, $autocomplete --}}
<div class="field">
    <label for="{{ $name }}">{{ $label }}</label>
    <div class="input-wrap has-toggle">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><rect x="4" y="11" width="16" height="9" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
        <input id="{{ $name }}" class="input @error($name) is-invalid @enderror" type="password" name="{{ $name }}" required autocomplete="{{ $autocomplete ?? 'current-password' }}" @isset($minlength) minlength="{{ $minlength }}" @endisset>
        <button type="button" class="pw-toggle" aria-label="Show password" aria-pressed="false">
            <svg class="icon-show" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
            <svg class="icon-hide" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19M14.12 14.12a3 3 0 1 1-4.24-4.24M1 1l22 22"/></svg>
        </button>
    </div>
    @error($name)<div class="field-error">{{ $message }}</div>@enderror
</div>
