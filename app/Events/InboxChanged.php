<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Something changed in a company's inbox (new message, delivery receipt,
 * chat status, unread count). Open chat screens refresh just that chat.
 */
class InboxChanged implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public int $companyId,
        public ?int $conversationId = null,
        public string $kind = 'message',
    ) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('company.'.$this->companyId)];
    }

    public function broadcastAs(): string
    {
        return 'inbox';
    }

    public function broadcastWith(): array
    {
        return ['conversation_id' => $this->conversationId, 'kind' => $this->kind];
    }
}
