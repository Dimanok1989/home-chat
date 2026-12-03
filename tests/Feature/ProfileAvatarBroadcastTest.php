<?php

namespace Tests\Feature;

use App\Events\ProfileUpdated;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\UsesDatabaseTransactions;
use Tests\TestCase;

class ProfileAvatarBroadcastTest extends TestCase
{
    use UsesDatabaseTransactions;

    public function test_avatar_replacement_and_removal_are_broadcast_to_the_shared_profile_channel(): void
    {
        Storage::fake('local');
        Event::fake([ProfileUpdated::class]);
        $this->freezeTime();

        $user = User::factory()->create();
        $this->actingAs($user);

        $firstUrl = $this->postJson('/api/profile', [
            'name' => $user->name,
            'avatar' => UploadedFile::fake()->image('first.png'),
        ])->assertOk()->json('profile.avatar_url');

        $secondUrl = $this->postJson('/api/profile', [
            'name' => $user->name,
            'avatar' => UploadedFile::fake()->image('second.png'),
        ])->assertOk()->json('profile.avatar_url');

        $this->assertNotSame($firstUrl, $secondUrl);
        Event::assertDispatched(ProfileUpdated::class, fn (ProfileUpdated $event) => $event->broadcastOn()[0]->name === 'private-chat.profiles'
            && $event->broadcastWith()['avatar_url'] === $secondUrl);

        $this->postJson('/api/profile', [
            'name' => $user->name,
            'remove_avatar' => true,
        ])->assertOk()->assertJsonPath('profile.avatar_url', null);

        Event::assertDispatched(ProfileUpdated::class, fn (ProfileUpdated $event) => $event->broadcastWith()['avatar_url'] === null
            && $event->broadcastWith()['has_avatar'] === false);
        Event::assertDispatchedTimes(ProfileUpdated::class, 3);
    }
}
