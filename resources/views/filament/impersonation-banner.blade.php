<div style="position: sticky; top: 0; z-index: 60; display: flex; flex-wrap: wrap; gap: .75rem; align-items: center; justify-content: center; padding: .55rem 1rem; background: #f59e0b; color: #1f1300; font-weight: 600; font-size: .9rem;">
    <span>You are logged in as {{ auth()->user()?->name }} ({{ auth()->user()?->email }}) for support.</span>
    <a href="{{ route('impersonate.stop') }}" style="background: #1f1300; color: #fff; padding: .3rem .8rem; border-radius: .5rem; text-decoration: none;">Return to super admin</a>
</div>
