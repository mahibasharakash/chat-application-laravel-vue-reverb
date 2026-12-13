<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** Tells a user's friends to refresh their stories bar (a story was posted or deleted). */
class StoriesChanged implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    /** @param int[] $targetIds */
    public function __construct(public int $userId, public array $targetIds) {}

    public function broadcastOn(): array
    {
        return array_map(fn ($id) => new PrivateChannel('chat.' . $id), $this->targetIds);
    }

    public function broadcastAs(): string
    {
        return 'stories.updated';
    }

    public function broadcastWith(): array
    {
        return ['user_id' => $this->userId];
    }
}
