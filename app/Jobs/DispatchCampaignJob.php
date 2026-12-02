<?php

namespace App\Jobs;

use App\Models\Campaign;
use App\Services\Campaign\SendCampaignService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Fan a running campaign out into one queued message per recipient.
 */
class DispatchCampaignJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(
        public Campaign $campaign
    ) {}

    public function handle(SendCampaignService $service): void
    {
        $service->dispatchToRecipients($this->campaign);
    }

    public function failed(Throwable $e): void
    {
        Log::error('Campaign dispatch failed', ['campaign' => $this->campaign->id, 'error' => $e->getMessage()]);

        $this->campaign->updateQuietly([
            'status' => 'failed',
            'completed_at' => now(),
            'metadata' => array_merge($this->campaign->metadata ?? [], ['dispatch_error' => $e->getMessage()]),
        ]);
    }
}
