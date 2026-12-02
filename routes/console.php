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
