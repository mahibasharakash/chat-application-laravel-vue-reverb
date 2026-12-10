<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** Tells newly added members (on their personal channel) that a group now exists for them. */
class GroupCreated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    /** @param int[] $userIds */
    public function __construct(public int $groupId, public array $userIds) {}

    public function broadcastOn(): array
    {
        return array_map(fn ($id) => new PrivateChannel('chat.' . $id), $this->userIds);
    }

    public function broadcastAs(): string
    {
        return 'group.added';
    }

    public function broadcastWith(): array
    {
        return ['group_id' => $this->groupId];
    }
}
