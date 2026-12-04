<?php

namespace App\Events;

use App\Models\ChatRoom;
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

    public function broadcastOn(): array
    {
        return ChatRoom::find($this->roomId)?->messageBroadcastChannels() ?? [];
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
