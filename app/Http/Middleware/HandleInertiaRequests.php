<?php

namespace App\Http\Middleware;

use App\Models\Conversation;
use App\Services\Admin\ImpersonationService;
use App\Services\Billing\BillingService;
use App\Support\CompanyContext;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Middleware;

/**
 * Data every page of the WatNexus app gets: who is signed in, the company,
 * the sidebar badges, flash messages, banners and the real-time settings.
 */
class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        $user = $request->user();
        $company = $user ? app(CompanyContext::class)->get() : null;
        $panel = $request->is('super-admin*') ? 'super-admin' : 'admin';

        return array_merge(parent::share($request), [
            'panel' => $panel,
            'auth' => fn () => $user ? [
                'user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email],
                'can_manage' => (bool) $user->canManageCompany(),
                'is_super_admin' => $user->isSuperAdmin(),
            ] : null,
            'company' => fn () => $company ? [
                'id' => $company->id,
                'name' => $company->name,
                'country' => $company->countryIso2(),
                'dial_code' => $company->dialCode(),
            ] : null,
            'badges' => fn () => $company && $panel === 'admin' ? [
                'chat' => (int) Conversation::query()->sum('unread_count'),
            ] : [],
            'banners' => fn () => $this->banners($request, $company, $panel),
            'flash' => fn () => array_filter([
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'warning' => $request->session()->get('warning'),
                'info' => $request->session()->get('info'),
            ]),
            'realtime' => fn () => config('broadcasting.default') === 'reverb' ? [
                'key' => config('broadcasting.connections.reverb.key'),
                'host' => config('reverb.apps.apps.0.options.host') ?: $request->getHost(),
                'port' => (int) (config('reverb.apps.apps.0.options.port') ?: 443),
                'scheme' => config('reverb.apps.apps.0.options.scheme') ?: 'https',
            ] : null,
        ]);
    }

    /** @return array<int, array{tone: string, text: string, link?: ?string, linkLabel?: ?string}> */
    protected function banners(Request $request, $company, string $panel): array
    {
        $banners = [];
        $impersonation = app(ImpersonationService::class);

        if ($impersonation->isImpersonating() && $user = $request->user()) {
            $banners[] = [
                'tone' => 'warning',
                'text' => "You are logged in as {$user->name} ({$user->email}) for support.",
                'link' => route('impersonate.stop'),
                'linkLabel' => 'Return to super admin',
                'external' => true,
            ];
        }

        if (! $company || $panel !== 'admin' || $request->routeIs('app.billing')) {
            return $banners;
        }

        $billing = app(BillingService::class);
        $state = rescue(fn () => $billing->state($company), null, false);

        if (! $state) {
            return $banners;
        }

        $danger = in_array($state['status'], ['expired', 'none'], true);
        $soon = in_array($state['status'], ['trialing', 'active'], true) && $state['days_left'] <= 3;
        $paused = ! $danger && ! $soon ? rescue(fn () => $billing->pausedNumbers($company)->count(), 0, false) : 0;
        $plan = $state['plan'];
        $days = $state['days_left'].' '.Str::plural('day', $state['days_left']);

        $text = match (true) {
            $paused > 0 => "{$paused} WhatsApp ".Str::plural('number', $paused).' '.($paused === 1 ? 'is' : 'are')
                ." paused: your {$plan?->display_name} plan includes {$plan?->whatsapp_numbers_limit}. Upgrade or choose which numbers to use.",
            $state['status'] === 'expired' => ($plan?->isTrial() ? 'Your free trial has ended.' : 'Your plan has ended.').' Messages are paused until you pay.',
            $state['status'] === 'none' => 'Choose a plan to start sending messages.',
            $soon && $state['status'] === 'trialing' => "Your free trial ends in {$days}.",
            $soon => "Your plan ends in {$days}.",
            default => null,
        };

        if ($text) {
            $canManage = $request->user()?->canManageCompany();
            $banners[] = [
                'tone' => $danger || $paused ? 'danger' : 'info',
                'text' => $text.($canManage ? '' : ' Ask your company admin to renew.'),
                'link' => $canManage && \Illuminate\Support\Facades\Route::has('app.billing') ? route('app.billing') : null,
                'linkLabel' => $paused ? 'Open Billing' : 'Pay with M-Pesa',
            ];
        }

        return $banners;
    }
}
