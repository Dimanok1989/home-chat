<?php

namespace Tests\Feature;

use App\Models\ChatRoom;
use App\Models\User;
use Tests\Concerns\UsesDatabaseTransactions;
use Tests\TestCase;

class ChatRoomMembersTest extends TestCase
{
    use UsesDatabaseTransactions;

    public function test_members_are_sorted_by_last_visit_then_profile_update_and_search_applies_before_limit(): void
    {
        $visit = now()->subHour();
        $owner = User::factory()->create(['last_seen_at' => $visit]);
        $recent = User::factory()->create(['last_seen_at' => now()]);
        $olderUpdate = User::factory()->create([
            'last_seen_at' => $visit,
            'updated_at' => now()->subDay(),
        ]);
        $match = User::factory()->create(['name' => 'Find This Member', 'last_seen_at' => null]);
        $others = User::factory()->count(40)->create(['last_seen_at' => $visit->copy()->subHour()]);
        $room = ChatRoom::createGroup('Команда', $others->modelKeys(), $owner->id);
        $room->users()->attach([$recent->id, $olderUpdate->id, $match->id]);
        $url = "/api/chat-rooms/{$room->id}/members";

        $this->actingAs($owner)->getJson($url)
            ->assertOk()
            ->assertJsonCount(40, 'members')
            ->assertJsonPath('members.0.id', $recent->id)
            ->assertJsonPath('members.1.id', $owner->id)
            ->assertJsonPath('members.1.last_seen_at', $owner->fresh()->last_seen_at->toISOString())
            ->assertJsonPath('members.2.id', $olderUpdate->id);

        $this->getJson($url.'?search=Find%20This')
            ->assertOk()
            ->assertJsonCount(1, 'members')
            ->assertJsonPath('members.0.id', $match->id)
            ->assertJsonPath('members.0.last_seen_at', null);
    }

    public function test_global_and_direct_rooms_list_only_linked_users(): void
    {
        $member = User::factory()->create();
        $peer = User::factory()->create(['name' => 'Unique Room Member']);
        $outsider = User::factory()->create(['name' => 'Unique Room Outsider']);
        $global = ChatRoom::query()->create(['type' => ChatRoom::TYPE_GLOBAL]);
        $global->users()->attach([$member->id, $peer->id]);
        $direct = ChatRoom::findOrCreateDirect($member->id, $peer->id);

        foreach ([$global, $direct] as $room) {
            $this->actingAs($member)->getJson("/api/chat-rooms/{$room->id}/members?search=Unique%20Room")
                ->assertOk()
                ->assertJsonCount(1, 'members')
                ->assertJsonPath('members.0.id', $peer->id);
        }

        $this->actingAs($outsider)->getJson("/api/chat-rooms/{$direct->id}/members")->assertForbidden();
    }
}
