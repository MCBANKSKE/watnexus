<?php

namespace App\Events;

use App\Models\Call;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A WhatsApp call rang, was answered, or ended. Every signed-in member of
 * the company sees incoming calls ring wherever they are in the app.
 */
class CallChanged implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public Call $call) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('company.'.$this->call->company_id)];
    }

    public function broadcastAs(): string
    {
        return 'call';
    }

    public function broadcastWith(): array
    {
        return $this->call->summary();
    }
}
