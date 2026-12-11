<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** Sent to each remaining member's personal channel when the creator deletes a group. */
class GroupDeleted implements ShouldBroadcastNow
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
        return 'group.deleted';
    }

    public function broadcastWith(): array
    {
        return ['group_id' => $this->groupId];
    }
}
