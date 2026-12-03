<?php

namespace Tests\Feature;

use App\Models\ChatRoom;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\UsesDatabaseTransactions;
use Tests\TestCase;

class GroupSettingsTest extends TestCase
{
    use UsesDatabaseTransactions;

    public function test_group_details_are_visible_to_members_and_only_the_creator_can_edit_them(): void
    {
        $creator = User::factory()->create();
        $member = User::factory()->create();
        $outsider = User::factory()->create();

        $roomId = $this->actingAs($creator)->postJson('/api/chat-rooms/group', [
            'name' => 'Команда',
            'user_ids' => [$member->id],
        ])->assertCreated()
            ->assertJsonPath('room.creator_id', $creator->id)
            ->assertJsonCount(2, 'room.members')
            ->json('room.id');

        $url = "/api/chat-rooms/{$roomId}/group";

        $this->actingAs($member)->patchJson($url, ['name' => 'Другое название'])->assertForbidden();
        $this->actingAs($outsider)->patchJson($url, ['name' => 'Другое название'])->assertForbidden();
        $this->getJson('/api/chat-rooms')->assertJsonMissing(['id' => $roomId, 'type' => ChatRoom::TYPE_GROUP]);

        $this->actingAs($creator)->patchJson($url, [
            'name' => 'Проект',
            'description' => 'Обсуждение проекта',
        ])->assertOk()->assertJsonPath('room.title', 'Проект');

        $this->actingAs($member)->getJson('/api/chat-rooms')
            ->assertJsonFragment(['description' => 'Обсуждение проекта']);
    }

    public function test_group_avatar_requires_membership_and_can_be_removed(): void
    {
        Storage::fake('local');
        $creator = User::factory()->create();
        $member = User::factory()->create();
        $outsider = User::factory()->create();
        $room = ChatRoom::createGroup('Команда', [$member->id], $creator->id);
        $url = "/api/chat-rooms/{$room->id}/group";

        $avatarUrl = $this->actingAs($creator)->post($url, [
            '_method' => 'PATCH',
            'name' => 'Команда',
            'avatar' => UploadedFile::fake()->image('group.png'),
        ], ['Accept' => 'application/json'])->assertOk()->json('room.avatar_url');

        $path = $room->refresh()->avatar_path;
        Storage::disk('local')->assertExists($path);
        $this->actingAs($member)->get($avatarUrl)->assertOk();
        $this->actingAs($outsider)->get($avatarUrl)->assertForbidden();

        $this->actingAs($creator)->patchJson($url, [
            'name' => 'Команда',
            'remove_avatar' => true,
        ])->assertOk()->assertJsonPath('room.avatar_url', null);

        Storage::disk('local')->assertMissing($path);
        $this->get($avatarUrl)->assertNotFound();
    }
}
