<?php

use App\Models\Campaign;
use App\Models\Scopes\CompanyScope;
use App\Models\WhatsAppAccount;
use App\Jobs\SyncTemplatesJob;
use App\Services\Campaign\SendCampaignService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| Start campaigns whose scheduled time has arrived.
*/
Artisan::command('campaigns:dispatch-scheduled', function (SendCampaignService $service) {
    Campaign::withoutGlobalScope(CompanyScope::class)
        ->where('status', 'scheduled')
        ->where('scheduled_at', '<=', now())
        ->orderBy('scheduled_at')
        ->each(function (Campaign $campaign) use ($service) {
            try {
                $service->handle($campaign);
                $this->info("Campaign #{$campaign->id} started.");
            } catch (\RuntimeException $e) {
                $campaign->update([
                    'status' => 'failed',
                    'metadata' => array_merge($campaign->metadata ?? [], ['dispatch_error' => $e->getMessage()]),
                ]);
                $this->error("Campaign #{$campaign->id}: {$e->getMessage()}");
            }
        });
})->purpose('Send scheduled campaigns that are due');

/*
| Keep template approval statuses fresh.
*/
Artisan::command('whatsapp:sync-templates', function () {
    WhatsAppAccount::withoutGlobalScope(CompanyScope::class)
        ->where('status', 'connected')
        ->each(fn (WhatsAppAccount $account) => SyncTemplatesJob::dispatch($account));
})->purpose('Sync message templates from Meta for every connected account');

Schedule::command('campaigns:dispatch-scheduled')->everyMinute()->withoutOverlapping();
Schedule::command('whatsapp:sync-templates')->hourly();

// Heartbeat so `php artisan watnexus:check` can tell whether the scheduler runs.
Schedule::call(fn () => \Illuminate\Support\Facades\Cache::forever('watnexus:scheduler-heartbeat', now()->toIso8601String()))
    ->everyMinute()
    ->name('scheduler-heartbeat');

/*
| Billing: expire ended trials/plans and email reminders.
*/
Artisan::command('billing:check-subscriptions', function () {
    $ending = 0;
    $ended = 0;

    \App\Models\CompanySubscription::query()
        ->whereIn('status', ['trialing', 'active'])
        ->with(['company', 'plan'])
        ->each(function (\App\Models\CompanySubscription $subscription) use (&$ending, &$ended) {
            $company = $subscription->company;
            $endsAt = $subscription->status === 'trialing' ? ($subscription->trial_ends_at ?? $subscription->ends_at) : $subscription->ends_at;

            if (! $company || ! $endsAt) {
                return;
            }

            $recipients = $company->users()->wherePivot('is_active', true)->get();
            $meta = $subscription->metadata ?? [];

            if ($endsAt->isPast()) {
                $subscription->update(['status' => 'expired', 'metadata' => array_merge($meta, ['expired_notified_at' => now()->toIso8601String()])]);
                \Illuminate\Support\Facades\Notification::send($recipients, new \App\Notifications\SubscriptionReminder($company, $subscription, 'ended'));
                $ended++;

                return;
            }

            $key = 'ending_notified_for';
            if ($endsAt->lte(now()->addDays(3)) && ($meta[$key] ?? null) !== $endsAt->toDateString()) {
                $subscription->update(['metadata' => array_merge($meta, [$key => $endsAt->toDateString()])]);
                \Illuminate\Support\Facades\Notification::send($recipients, new \App\Notifications\SubscriptionReminder($company, $subscription, 'ending'));
                $ending++;
            }
        });

    // Prompts nobody answered: ask Safaricom for the result.
    \App\Models\Payment::withoutGlobalScopes()
        ->where('status', 'pending')->where('method', 'stk')
        ->where('created_at', '<=', now()->subMinute())
        ->each(fn (\App\Models\Payment $payment) => app(\App\Services\Billing\BillingService::class)->refresh($payment));

    $this->info("Reminders sent: {$ending} ending soon, {$ended} ended.");
})->purpose('Expire ended subscriptions and email billing reminders');

/*
| Billing: tell Safaricom where to send Paybill payments. Run once per environment.
*/
Artisan::command('billing:register-c2b-urls {--c2b-version= : v1 or v2 (default: MPESA_C2B_VERSION, then the other one)}', function (\App\Services\Billing\MpesaClient $mpesa) {
    $token = \App\Services\Billing\MpesaClient::callbackToken();
    $confirm = route('billing.callbacks.c2b.confirm', $token);
    $validate = route('billing.callbacks.c2b.validate', $token);

    if (! str_starts_with($confirm, 'https://')) {
        $this->warn('Safaricom requires https callback URLs. Set APP_URL to your https domain first.');
    }

    $this->line("Paybill: {$mpesa->shortcode()} ({$mpesa->baseUrl()})");
    $this->line("Confirmation URL: {$confirm}");
    $this->line("Validation URL:   {$validate}");

    try {
        $mpesa->forgetToken();
        $mpesa->accessToken();
        $this->line('Access token: OK (consumer key and secret accepted)');
    } catch (\RuntimeException $e) {
        $this->error('Access token: FAILED. Check MPESA_CONSUMER_KEY / MPESA_CONSUMER_SECRET and MPESA_ENV.');

        return 1;
    }

    $preferred = $this->option('c2b-version') ?: (config('services.mpesa.c2b_version') === 'v2' ? 'v2' : 'v1');
    $versions = $this->option('c2b-version') ? [$preferred] : array_unique([$preferred, $preferred === 'v1' ? 'v2' : 'v1']);

    foreach ($versions as $version) {
        try {
            $response = $mpesa->registerC2bUrls($confirm, $validate, $version);
            $this->info("Registered with C2B {$version}: ".($response['ResponseDescription'] ?? 'Success'));
            if ($version !== config('services.mpesa.c2b_version', 'v1')) {
                $this->warn("Set MPESA_C2B_VERSION={$version} in .env so future registrations use it.");
            }

            return 0;
        } catch (\App\Services\Billing\InvalidMpesaTokenException $e) {
            $this->error($e->getMessage());
        } catch (\RuntimeException $e) {
            if (str_contains(strtolower($e->getMessage()), 'already registered')) {
                $this->warn('Safaricom says URLs are already registered for this Paybill. It does not say which ones.');
                $this->line('  • If they are the URLs above (registered earlier), nothing else to do. Test: pay KES 10 via Paybill with a company\'s account number; it should appear under Super Admin → Payments within seconds.');
                $this->line('  • If another system registered them, Paybill payments go there instead. Safaricom must delete them first: Daraja portal → URL Management, or email apisupport@safaricom.co.ke with the Paybill number. Then run this again.');

                return 0;
            }

            $this->error($e->getMessage());

            return 1;
        }
    }

    $this->newLine();
    $this->warn('Your keys work, but this Daraja app is not allowed to register Paybill URLs. Check on developer.safaricom.co.ke:');
    $this->line('  1. My Apps → your production (Go-Live) app → Products: it must include "C2B" (Customer To Business Register URL), not only "M-Pesa Express".');
    $this->line("  2. The app is linked to Paybill {$mpesa->shortcode()} (Go-Live was done for this shortcode).");
    $this->line('  3. MPESA_CONSUMER_KEY / MPESA_CONSUMER_SECRET are that app\'s production keys, not a sandbox app\'s.');
    $this->line('If the app only offers M-Pesa Express, ask Safaricom (apisupport@safaricom.co.ke) to add C2B to it for this Paybill, then run this again.');
    $this->line('Until then, STK prompts still work; Paybill payments without a prompt will not be matched automatically.');

    return 1;
})->purpose('Register the M-Pesa Paybill confirmation and validation URLs');

Schedule::command('billing:check-subscriptions')->everyFifteenMinutes()->withoutOverlapping();
