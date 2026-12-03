<?php

namespace App\Events;

use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class MessagesRead implements ShouldBroadcastNow
{
    /** @param list<int> $firstReadIds */
    public function __construct(
        public int $roomId,
        public int $userId,
        public int $messageId,
        public array $firstReadIds,
        public string $readAt,
    ) {}

    public function broadcastOn(): PresenceChannel
    {
        return new PresenceChannel('chat.room.'.$this->roomId);
    }

    public function broadcastAs(): string
    {
        return 'MessagesRead';
    }

    public function broadcastWith(): array
    {
        return [
            'chat_room_id' => $this->roomId,
            'user_id' => $this->userId,
            'last_read_message_id' => $this->messageId,
            'first_read_ids' => $this->firstReadIds,
            'read_at' => $this->readAt,
        ];
    }
}
