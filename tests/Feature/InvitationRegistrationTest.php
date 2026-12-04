<?php

namespace Tests\Feature;

use App\Models\ChatRoom;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\UsesDatabaseTransactions;
use Tests\TestCase;

class InvitationRegistrationTest extends TestCase
{
    use UsesDatabaseTransactions;

    public function test_a_guest_can_register_once_with_an_invitation_and_a_profile_photo(): void
    {
        $this->withoutVite();
        Storage::fake('local');

        $url = $this->invitationUrl();

        $this->get($url)->assertOk()->assertViewIs('register');
        $this->post($url, ['username' => 'invitee'])->assertSessionHasErrors(['name', 'password']);

        $this->post($url, [
            'username' => 'invitee',
            'name' => 'Новый пользователь',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
            'avatar' => UploadedFile::fake()->image('profile.png'),
        ])->assertRedirect('/chat');

        $user = User::query()->where('username', 'invitee')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        Storage::disk('local')->assertExists($user->avatar_path);

        Auth::logout();
        $this->get($url)->assertRedirect(route('login'));
        $this->post($url)->assertRedirect(route('login'));

        $this->post(route('login.submit'), [
            'login' => 'invitee',
            'password' => 'new-password',
        ])->assertRedirect('/chat');
        $this->assertAuthenticatedAs($user);
    }

    public function test_invitation_expires_after_fifteen_minutes_on_both_get_and_post(): void
    {
        $this->withoutVite();
        $this->freezeSecond();
        $url = $this->invitationUrl();

        $this->travel(899)->seconds();
        $this->get($url)->assertOk();

        $this->travel(1)->second();
        $this->get($url)->assertRedirect(route('login'));
        $this->get(route('login'))->assertOk()->assertViewIs('login');
        $this->post($url, [
            'username' => 'late-invitee',
            'name' => 'Поздний гость',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertRedirect(route('login'));
        $this->assertDatabaseMissing('users', ['username' => 'late-invitee']);
        $this->assertGuest();
    }

    public function test_registration_starts_with_no_unread_history_in_all_global_rooms(): void
    {
        $sender = User::factory()->create();
        $firstRoom = ChatRoom::query()->create(['type' => ChatRoom::TYPE_GLOBAL, 'name' => 'Общий чат 1']);
        $secondRoom = ChatRoom::query()->create(['type' => ChatRoom::TYPE_GLOBAL, 'name' => 'Общий чат 2']);
        $privateRoom = ChatRoom::createGroup('Закрытая группа', [$sender->id], $sender->id);

        $history = [];
        foreach ([$firstRoom, $secondRoom] as $room) {
            $history[$room->id] = $room->messages()->create([
                'user_id' => $sender->id,
                'body' => 'Сообщение до регистрации',
            ]);
        }

        $url = $this->invitationUrl();
        $this->post($url, [
            'username' => 'new-reader',
            'name' => 'Новый участник',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertRedirect('/chat');

        $user = User::query()->where('username', 'new-reader')->firstOrFail();
        $rooms = collect($this->getJson('/api/chat-rooms')->assertOk()->json('rooms'))->keyBy('id');

        foreach ($history as $roomId => $message) {
            $this->assertSame(0, $rooms[$roomId]['unread_count']);
            $this->assertSame($message->id, $rooms[$roomId]['last_read_message_id']);
            $this->assertNull($message->refresh()->first_read_at);
        }
        $this->assertFalse($rooms->has($privateRoom->id));

        $secondRoom->messages()->create([
            'user_id' => $sender->id,
            'body' => 'Сообщение после регистрации',
        ]);

        $this->assertSame(1, $secondRoom->unreadCountFor($user->id));
    }

    private function invitationUrl(): string
    {
        $this->postJson('/api/invitations')->assertUnauthorized();

        $url = $this->actingAs(User::factory()->create())
            ->postJson('/api/invitations', ['expires_in_hours' => 24])
            ->assertCreated()
            ->json('invitation.url');

        Auth::logout();

        return $url;
    }
}
