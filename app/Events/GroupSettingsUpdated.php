<?php

namespace App\Events;

use App\Models\ChatRoom;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class GroupSettingsUpdated implements ShouldBroadcastNow
{
    public function __construct(private ChatRoom $room) {}

    public function broadcastOn(): PresenceChannel
    {
        return new PresenceChannel('chat.room.'.$this->room->id);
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
