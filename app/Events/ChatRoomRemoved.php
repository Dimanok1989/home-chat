<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class ChatRoomRemoved implements ShouldBroadcastNow
{
    public function __construct(private int $roomId, private int $userId) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('chat.user.'.$this->userId);
    }

    public function broadcastAs(): string
    {
        return 'ChatRoomRemoved';
    }

    public function broadcastWith(): array
    {
        return ['chat_room_id' => $this->roomId];
    }
}
