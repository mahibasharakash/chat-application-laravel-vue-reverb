<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * One event type for everything about a call, sent to one person's private channel:
 * incoming | joined | left | declined | ended | signal (WebRTC offer / answer / ICE candidate)
 */
class CallEvent implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public int $targetUserId, public string $kind, public array $payload = []) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('chat.' . $this->targetUserId)];
    }

    public function broadcastAs(): string
    {
        return 'call.event';
    }

    public function broadcastWith(): array
    {
        return ['kind' => $this->kind] + $this->payload;
    }
}
