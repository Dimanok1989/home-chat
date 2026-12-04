<?php

namespace Tests\Feature;

use App\Events\UserAdminGranted;
use App\Events\UserDeleted;
use App\Events\UserRestored;
use App\Models\ChatRoom;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\UsesDatabaseTransactions;
use Tests\TestCase;

class AdminUsersTest extends TestCase
{
    use UsesDatabaseTransactions;

    public function test_only_admins_can_manage_users_and_an_admin_cannot_delete_their_account(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $user = User::factory()->create(['name' => 'Николай', 'username' => 'admin_test_person']);

        $this->actingAs($user)->getJson('/api/admin/users')->assertForbidden();
        $this->getJson("/api/admin/users/{$admin->id}")->assertForbidden();
        $this->deleteJson("/api/admin/users/{$admin->id}")->assertForbidden();

        $this->actingAs($admin)->getJson('/api/admin/users?q=admin_test_person')
            ->assertOk()->assertJsonCount(1, 'users')->assertJsonPath('users.0.id', $user->id);
        $this->deleteJson("/api/admin/users/{$admin->id}")->assertForbidden();
        $this->assertNotSoftDeleted($admin);
    }

    public function test_only_admins_can_grant_admin_access_to_active_users(): void
    {
        Event::fake([UserAdminGranted::class]);
        $admin = User::factory()->create(['is_admin' => true]);
        $user = User::factory()->create();
        $deleted = User::factory()->create();
        $deleted->delete();
        $url = "/api/admin/users/{$user->id}/administrator";

        $this->actingAs($user)->putJson($url)->assertForbidden();
        $this->assertFalse($user->fresh()->is_admin);

        $this->actingAs($admin)->putJson("/api/admin/users/{$deleted->id}/administrator")->assertNotFound();
        $this->assertDatabaseHas('users', ['id' => $deleted->id, 'is_admin' => false]);
        $this->putJson($url)->assertNoContent();
        $this->putJson($url)->assertNoContent();
        $this->assertTrue($user->fresh()->is_admin);
        Event::assertDispatchedTimes(UserAdminGranted::class, 1);

        $this->actingAs($user->fresh())->getJson('/api/admin/users')->assertOk();
    }

    public function test_deleted_users_can_be_found_and_restored_without_losing_chat_history(): void
    {
        Event::fake([UserDeleted::class, UserRestored::class]);
        $admin = User::factory()->create(['is_admin' => true]);
        $member = User::factory()->create();
        $target = User::factory()->create(['name' => 'Deleted Peer', 'username' => 'restore_test_peer']);
        $group = ChatRoom::createGroup('Группа', [$target->id], $member->id);
        $direct = ChatRoom::findOrCreateDirect($member->id, $target->id);
        $direct->update(['last_message_at' => now()]);
        foreach ([$group, $direct] as $room) {
            Message::query()->create([
                'chat_room_id' => $room->id,
                'user_id' => $target->id,
                'body' => 'Сообщение из истории',
            ]);
        }

        $url = "/api/admin/users/{$target->id}";
        $this->actingAs($admin)->getJson($url)
            ->assertOk()->assertJsonPath('user.messages_count', 2)
            ->assertJsonPath('user.groups_count', 1)->assertJsonPath('user.direct_chats_count', 1);
        $this->deleteJson($url)->assertNoContent();
        $this->assertSoftDeleted($target);
        Event::assertDispatched(UserDeleted::class, fn ($event) => $event->userId === $target->id);
        $this->getJson($url)->assertOk()->assertJsonPath('user.is_deleted', true);
        $this->getJson('/api/admin/users?q=restore_test_peer')->assertOk()->assertJsonCount(0, 'users');
        foreach (['Deleted%20Peer', 'restore_test_peer'] as $query) {
            $this->getJson('/api/admin/users?deleted=1&q='.$query)
                ->assertOk()->assertJsonCount(1, 'users')
                ->assertJsonPath('users.0.id', $target->id)
                ->assertJsonPath('users.0.is_deleted', true);
        }

        $this->actingAs($member)->getJson('/api/chat-rooms')->assertOk()
            ->assertJsonFragment(['title' => 'Deleted Peer'])
            ->assertJsonFragment(['is_deleted' => true]);
        $this->getJson("/api/chat-rooms/{$group->id}/members")->assertOk()
            ->assertJsonCount(1, 'members')->assertJsonPath('members.0.id', $member->id);
        $this->getJson('/api/users/search?q=Deleted')->assertOk()->assertJsonCount(0, 'users');

        foreach ([$group, $direct] as $room) {
            $this->getJson("/api/messages?room_id={$room->id}")->assertOk()
                ->assertJsonFragment(['body' => 'Сообщение из истории', 'user_name' => 'Deleted Peer']);
        }

        $this->postJson('/api/messages', ['room_id' => $direct->id, 'body' => 'Новое'])->assertForbidden();
        $this->postJson('/api/messages', ['user_id' => $target->id, 'body' => 'Новое'])
            ->assertUnprocessable();
        $this->postJson('/api/messages', ['room_id' => $group->id, 'body' => 'Новое'])->assertCreated();
        $this->assertSame(1, $direct->messages()->count());
        $this->assertSame(2, $group->messages()->count());

        $this->postJson($url.'/restore')->assertForbidden();
        $this->assertSoftDeleted($target);
        $this->actingAs($admin)->postJson($url.'/restore')->assertNoContent();
        $this->assertNotSoftDeleted($target);
        Event::assertDispatched(UserRestored::class, fn ($event) => $event->userId === $target->id);
        $this->getJson($url)->assertOk()->assertJsonPath('user.is_deleted', false);
        $this->getJson('/api/admin/users?deleted=1&q=restore_test_peer')->assertOk()->assertJsonCount(0, 'users');

        $this->actingAs($member)->getJson("/api/chat-rooms/{$group->id}/members")->assertOk()
            ->assertJsonFragment(['id' => $target->id]);
        $this->getJson('/api/chat-rooms')->assertOk()
            ->assertJsonFragment(['id' => $target->id, 'is_deleted' => false]);
        $this->postJson('/api/messages', ['room_id' => $direct->id, 'body' => 'После восстановления'])
            ->assertCreated();
        $this->assertSame(2, $direct->messages()->count());
    }
}
