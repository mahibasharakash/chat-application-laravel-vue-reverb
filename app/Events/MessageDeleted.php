<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** Tells the other person in a one-to-one chat that a message was deleted. */
class MessageDeleted implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public int $messageId, public int $senderId, public int $receiverId) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('chat.' . $this->receiverId)];
    }

    public function broadcastAs(): string
    {
        return 'message.deleted';
    }

    public function broadcastWith(): array
    {
        return ['message_id' => $this->messageId, 'sender_id' => $this->senderId];
    }
}
