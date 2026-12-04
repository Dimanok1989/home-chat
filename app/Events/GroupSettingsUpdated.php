<?php

namespace App\Events;

use App\Models\ChatRoom;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class GroupSettingsUpdated implements ShouldBroadcastNow
{
    public function __construct(private ChatRoom $room) {}

    public function broadcastOn(): array
    {
        return $this->room->messageBroadcastChannels();
    }

    public function broadcastAs(): string
    {
        return 'GroupSettingsUpdated';
    }

    public function broadcastWith(): array
    {
        return $this->room->groupSettings();
    }
}
