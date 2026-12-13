<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** Tells the owner of a story, live, that someone just watched it and what the new total is. */
class StoryViewed implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public int $ownerId, public int $storyId, public int $viewsCount) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('chat.' . $this->ownerId)];
    }

    public function broadcastAs(): string
    {
        return 'story.viewed';
    }

    public function broadcastWith(): array
    {
        return ['story_id' => $this->storyId, 'views_count' => $this->viewsCount];
    }
}
