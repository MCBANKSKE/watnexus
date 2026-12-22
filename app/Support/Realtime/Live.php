<?php

namespace App\Support\Realtime;

use App\Events\CallChanged;
use App\Events\InboxChanged;
use App\Models\Call;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Push live updates to open browsers. Never lets a websocket problem break
 * sending or receiving messages: on hosts without Reverb it does nothing,
 * and errors are swallowed (screens fall back to polling).
 */
class Live
{
    public static function enabled(): bool
    {
        return in_array(config('broadcasting.default'), ['reverb', 'pusher'], true);
    }

    /** Sent once per chat after the request or job finishes, when the data is saved. */
    public static function inbox(?int $companyId, ?int $conversationId = null, string $kind = 'message'): void
    {
        if (! $companyId || ! static::enabled()) {
            return;
        }

        defer(fn () => static::send(new InboxChanged($companyId, $conversationId, $kind)), "inbox-{$companyId}-{$conversationId}");
    }

    public static function call(Call $call): void
    {
        if (static::enabled()) {
            static::send(new CallChanged($call->fresh() ?? $call));
        }
    }

    protected static function send(object $event): void
    {
        try {
            broadcast($event);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
