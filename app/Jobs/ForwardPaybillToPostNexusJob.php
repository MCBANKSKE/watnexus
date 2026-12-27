<?php

namespace App\Jobs;

use App\Services\Billing\PostNexusPaybillForwarder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Retry passing a PostNexus PayBill payment on. PostNexus ignores a receipt
 * it already has, so retrying is safe. After the last try the payment stays
 * in failed_jobs (php artisan queue:retry) and in the log.
 */
class ForwardPaybillToPostNexusJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 10;

    public int $timeout = 20;

    /** @var array<int, int> about 2 days in all */
    public array $backoff = [30, 120, 300, 900, 1800, 3600, 7200, 14400, 43200];

    public function __construct(public array $payload) {}

    public function handle(PostNexusPaybillForwarder $forwarder): void
    {
        if (! $forwarder->send($this->payload)) {
            throw new RuntimeException('PostNexus did not accept PayBill payment '.($this->payload['TransID'] ?? ''));
        }
    }

    public function failed(\Throwable $e): void
    {
        Log::error('PostNexus PayBill payment could not be passed on', ['payload' => $this->payload, 'error' => $e->getMessage()]);
    }
}
