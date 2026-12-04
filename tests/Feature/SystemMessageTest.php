<?php

namespace Tests\Feature;

use App\Models\ChatRoom;
use App\Models\User;
use Tests\Concerns\UsesDatabaseTransactions;
use Tests\TestCase;

class SystemMessageTest extends TestCase
{
    use UsesDatabaseTransactions;

    public function test_only_the_global_chat_owner_can_send_a_system_message(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $global = ChatRoom::query()->global()->firstOrFail();
        $global->update(['creator_id' => $owner->id]);
        $group = ChatRoom::createGroup('Группа', [$member->id], $owner->id);
        $url = "/api/chat-rooms/{$global->id}/system-messages";
        $body = ['body' => 'Сообщение для всех'];

        $this->actingAs($member)->postJson($url, $body)->assertForbidden();
        $this->getJson('/api/chat-rooms')->assertJsonMissing(['can_send_system_message' => true]);
        $this->actingAs($owner)->getJson('/api/chat-rooms')->assertJsonFragment(['can_send_system_message' => true]);
        $this->actingAs($owner)->postJson("/api/chat-rooms/{$group->id}/system-messages", $body)->assertForbidden();
        $this->postJson($url, ['body' => '  '])->assertUnprocessable();
        $this->postJson($url, $body)->assertCreated()
            ->assertJsonPath('message.user_id', null)
            ->assertJsonPath('message.is_system', true)
            ->assertJsonPath('message.body', $body['body']);

        $this->assertDatabaseHas('messages', [
            'chat_room_id' => $global->id,
            'user_id' => null,
            'body' => $body['body'],
        ]);

        $this->actingAs($member)->getJson("/api/messages?room_id={$global->id}")
            ->assertOk()->assertJsonFragment(['body' => $body['body'], 'is_system' => true]);
    }
}
