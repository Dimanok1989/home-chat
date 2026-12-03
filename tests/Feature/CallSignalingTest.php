<?php

namespace Tests\Feature;

use App\Events\CallSignal;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

class CallSignalingTest extends TestCase
{
    use DatabaseTransactions;

    public function test_signal_preserves_sdp_and_call_identity(): void
    {
        Event::fake([CallSignal::class]);
        $caller = User::factory()->create();
        $target = User::factory()->create();
        $callId = (string) Str::uuid();
        $sdp = "v=0\r\na=ssrc:73 cname:{example}\r\n";

        $this->actingAs($caller)->postJson('/api/call/signal', [
            'target_user_id' => $target->id,
            'type' => 'offer',
            'payload' => ['sdp' => $sdp, 'call_id' => $callId, 'restart' => true],
        ])->assertOk();

        Event::assertDispatched(CallSignal::class, fn (CallSignal $event) => $event->targetUserId === $target->id
            && $event->data['caller_user_id'] === $caller->id
            && $event->data['call_id'] === $callId
            && $event->data['restart'] === true
            && $event->data['sdp'] === $sdp);
    }

    public function test_malformed_sdp_is_rejected_before_broadcasting(): void
    {
        Event::fake([CallSignal::class]);
        $caller = User::factory()->create();
        $target = User::factory()->create();

        $this->actingAs($caller)->postJson('/api/call/signal', [
            'target_user_id' => $target->id,
            'type' => 'answer',
            'payload' => ['sdp' => ['unexpected']],
        ])->assertUnprocessable()->assertJsonValidationErrors('payload.sdp');

        Event::assertNotDispatched(CallSignal::class);
    }

    public function test_ice_configuration_issues_signed_turn_credentials_to_authenticated_users(): void
    {
        config(['calls.turn_urls' => 'turn:relay.example.test:3478, turns:relay.example.test:5349', 'calls.turn_secret' => 'test-secret']);
        $user = User::factory()->create();
        $this->freezeTime(function () use ($user): void {
            $username = (now()->timestamp + 86400).':'.$user->id;
            $this->getJson('/api/call/ice')->assertUnauthorized();

            $response = $this->actingAs($user)->getJson('/api/call/ice')->assertOk();
            $response->assertJsonPath('iceServers.1.urls', ['turn:relay.example.test:3478', 'turns:relay.example.test:5349'])
                ->assertJsonPath('iceServers.1.username', $username)
                ->assertJsonPath('iceServers.1.credential', base64_encode(hash_hmac('sha1', $username, 'test-secret', true)));
            self::assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        });
    }
}
