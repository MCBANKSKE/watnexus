<?php

namespace App\Jobs;

use App\Models\WhatsAppPhoneNumber;
use App\Services\WhatsApp\Coexistence\CoexistenceSyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Ask Meta for a WhatsApp Business app number's contacts and chat history,
 * retrying for a while. Right after signup Meta often answers
 * "(#135000) Generic user error" because the number is still being set up;
 * the same request succeeds a few minutes later. Meta accepts it for 24 hours.
 */
class RequestCoexistenceSyncJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 6;

    /** @var array<int, int> about 1, 3, 10, 30 and 60 minutes */
    public array $backoff = [60, 180, 600, 1800, 3600];

    public function __construct(public int $numberId) {}

    public function handle(CoexistenceSyncService $sync): void
    {
        $number = WhatsAppPhoneNumber::withoutGlobalScopes()->find($this->numberId);

        if (! $number || ! CoexistenceSyncService::canRequest($number)) {
            return;
        }

        $errors = $sync->requestPending($number);

        if ($errors === []) {
            return;
        }

        // Meta said its 24 hours are over: retrying can't help.
        if (! CoexistenceSyncService::canRequest($number->fresh())) {
            return;
        }

        if ($this->attempts() >= $this->tries) {
            Log::warning('Coexistence sync still refused by WhatsApp after retries', ['number' => $number->id, 'errors' => $errors]);

            return;
        }

        $this->release($this->backoff[$this->attempts() - 1] ?? 3600);
    }
}
