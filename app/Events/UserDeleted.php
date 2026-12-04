<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class UserDeleted implements ShouldBroadcastNow
{
    public function __construct(public int $userId) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('chat.profiles');
    }

    public function broadcastAs(): string
    {
        return 'UserDeleted';
    }
}
