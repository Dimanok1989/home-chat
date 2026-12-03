<?php

namespace Tests\Feature;

use App\Events\MessagesRead;
use App\Models\ChatRoom;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\UsesDatabaseTransactions;
use Tests\TestCase;

class MessageReadReceiptsTest extends TestCase
{
    use UsesDatabaseTransactions;

    public function test_other_members_read_progress_is_broadcast_and_returned_with_messages(): void
    {
        $sender = User::factory()->create();
        $reader = User::factory()->create();
        $otherReader = User::factory()->create();
        $room = ChatRoom::createGroup('Команда', [$reader->id, $otherReader->id], $sender->id);
        $messagesUrl = "/api/messages?room_id={$room->id}";
        $readUrl = "/api/chat-rooms/{$room->id}/read";

        $this->actingAs($sender);
        $firstId = $this->postJson('/api/messages', ['room_id' => $room->id, 'body' => 'Первое'])
            ->assertCreated()->json('message.id');
        $secondId = $this->postJson('/api/messages', ['room_id' => $room->id, 'body' => 'Второе'])
            ->assertCreated()->json('message.id');

        $this->getJson($messagesUrl)->assertOk()->assertJsonPath('last_read_message_id_by_others', null);

        Event::fake([MessagesRead::class]);

        $this->travelTo(now()->startOfSecond());
        $firstReadAt = now()->toIso8601String();
        $this->actingAs($reader)->postJson($readUrl, ['last_read_message_id' => $secondId])
            ->assertOk()->assertJsonPath('last_read_message_id', $secondId);
        $this->postJson($readUrl, ['last_read_message_id' => $firstId])
            ->assertOk()->assertJsonPath('last_read_message_id', $secondId);

        Event::assertDispatchedTimes(MessagesRead::class, 1);
        Event::assertDispatched(MessagesRead::class, fn (MessagesRead $event) => $event->broadcastWith() === [
            'chat_room_id' => $room->id,
            'user_id' => $reader->id,
            'last_read_message_id' => $secondId,
            'first_read_ids' => [$firstId, $secondId],
            'read_at' => $firstReadAt,
        ]);

        $this->travel(5)->minutes();
        $this->actingAs($otherReader)->postJson($readUrl, ['last_read_message_id' => $secondId])
            ->assertOk();

        $this->actingAs($sender)->getJson($messagesUrl.'&context=unread')
            ->assertOk()
            ->assertJsonPath('last_read_message_id_by_others', $secondId)
            ->assertJsonPath('messages.0.first_read_at', $firstReadAt)
            ->assertJsonPath('messages.1.first_read_at', $firstReadAt);
    }
}
