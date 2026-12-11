<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** Tells one user (on their personal channel) that a request/accept/removal involving them happened. */
class FriendshipChanged implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public int $targetUserId) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('chat.' . $this->targetUserId)];
    }

    public function broadcastAs(): string
    {
        return 'friend.updated';
    }

    public function broadcastWith(): array
    {
        return [];
    }
}
