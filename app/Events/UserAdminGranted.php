<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class UserAdminGranted implements ShouldBroadcastNow
{
    public function __construct(private int $userId) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('chat.user.'.$this->userId);
    }

    public function broadcastAs(): string
    {
        return 'UserAdminGranted';
    }
}
