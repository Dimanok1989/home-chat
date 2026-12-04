<?php

namespace App\Events;

use App\Models\Message;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class MessageEdited implements ShouldBroadcastNow
{
    public function __construct(public Message $message) {}

    public function broadcastOn(): array
    {
        return $this->message->chatRoom?->messageBroadcastChannels() ?? [];
    }

    public function broadcastAs(): string
    {
        return 'MessageEdited';
    }

    public function broadcastWith(): array
    {
        return [
            'id' => $this->message->id,
            'chat_room_id' => $this->message->chat_room_id,
            'body' => $this->message->body,
            'edited_at' => $this->message->edited_at?->toIso8601String(),
            'link_preview' => $this->message->linkPreview?->toApiArray(),
            'preview' => Message::previewPayload($this->message)['preview'],
        ];
    }
}
