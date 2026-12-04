<?php

namespace App\Http\Controllers;

use App\Events\CallSignal;
use App\Events\MessageSent;
use App\Models\ChatRoom;
use App\Models\Message;
use App\Models\User;
use App\Support\BroadcastsChatRoomCreated;
use App\Support\BroadcastsUnreadCount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CallController extends Controller
{
    use BroadcastsChatRoomCreated;
    use BroadcastsUnreadCount;

    public function ice(Request $request): JsonResponse
    {
        $iceServers = [
            ['urls' => 'stun:stun.l.google.com:19302'],
        ];
        $urls = array_values(array_filter(array_map('trim', explode(',', (string) config('calls.turn_urls')))));
        $secret = (string) config('calls.turn_secret');

        if ($urls !== [] && $secret !== '') {
            $username = (now()->timestamp + 86400).':'.$request->user()->id;
            $iceServers[] = [
                'urls' => $urls,
                'username' => $username,
                'credential' => base64_encode(hash_hmac('sha1', $username, $secret, true)),
            ];
        }

        return response()->json(['iceServers' => $iceServers])->header('Cache-Control', 'private, no-store');
    }

    public function signal(Request $request): JsonResponse
    {
        $data = $request->validate([
            'target_user_id' => ['required', 'integer', Rule::exists('users', 'id')->withoutTrashed()],
            'type' => 'required|string|in:offer,answer,ice-candidate,hangup,camera-state',
            'payload' => 'required|array:call_id,sdp,video,restart,candidate,reason,enabled',
            'payload.call_id' => 'sometimes|uuid',
            'payload.sdp' => 'required_if:type,offer,answer|string|max:65536',
            'payload.video' => 'sometimes|boolean',
            'payload.restart' => 'sometimes|boolean',
            'payload.candidate' => 'required_if:type,ice-candidate|array:candidate,sdpMid,sdpMLineIndex,usernameFragment',
            'payload.candidate.candidate' => 'required_with:payload.candidate|string|max:4096',
            'payload.candidate.sdpMid' => 'nullable|string|max:256',
            'payload.candidate.sdpMLineIndex' => 'nullable|integer|min:0|max:65535',
            'payload.candidate.usernameFragment' => 'nullable|string|max:256',
            'payload.reason' => 'sometimes|string|in:ended,rejected,busy,timeout,connection,signal,media,unsupported',
            'payload.enabled' => 'required_if:type,camera-state|boolean',
        ]);

        $payload = array_merge($data['payload'], [
            'type' => $data['type'],
            'caller_user_id' => (int) $request->user()->id,
        ]);

        broadcast(new CallSignal((int) $data['target_user_id'], $payload));

        return response()->json(['status' => 'ok']);
    }

    public function history(Request $request): JsonResponse
    {
        $data = $request->validate([
            'room_id' => 'required|integer|exists:chat_rooms,id',
            'caller_user_id' => ['required', 'integer', Rule::exists('users', 'id')->withoutTrashed()],
            'duration' => 'nullable|integer|min:0',
            'was_answered' => 'required|boolean',
            'video' => 'sometimes|boolean',
        ]);

        /** @var User $user */
        $user = $request->user();
        $room = ChatRoom::query()->findOrFail((int) $data['room_id']);

        \Illuminate\Support\Facades\Log::debug('[CallController] history', [
            'user' => $user->id,
            'room' => $room->id,
            'caller_user_id' => $data['caller_user_id'],
            'duration' => $data['duration'] ?? null,
            'was_answered' => $data['was_answered'],
        ]);

        if (! $room->isAccessibleBy($user)) {
            abort(403);
        }

        $callerUserId = (int) $data['caller_user_id'];
        $duration = (int) ($data['duration'] ?? 0);
        $wasAnswered = (bool) $data['was_answered'];

        // The message prefix identifies the call type in chat history.
        $prefix = $request->boolean('video') ? "\u{1F4F9}" : "\u{1F4DE}";

        if ($wasAnswered) {
            $minutes = intdiv($duration, 60);
            $seconds = $duration % 60;
            $durationStr = $minutes > 0
                ? sprintf('%d:%02d', $minutes, $seconds)
                : sprintf('0:%02d', $seconds);

            $body = "$prefix $durationStr";
        } else {
            // If the current user is the caller, they cancelled before answer.
            // If the current user is the callee, they rejected the call.
            $isCaller = $callerUserId === (int) $user->id;
            $body = $isCaller
                ? "$prefix Звонок был отменен"
                : "$prefix Звонок был отклонен";
        }

        $wasFirstMessage = $room->last_message_at === null;

        $message = DB::transaction(function () use ($room, $body, $callerUserId, $user) {
            $room->ensureCanSendToDirectPeer($user->id);

            $message = Message::query()->create([
                'user_id' => $callerUserId,
                'chat_room_id' => $room->id,
                'reply_to_id' => null,
                'body' => $body,
            ]);

            $room->update(['last_message_at' => $message->created_at]);

            return $message->load(['attachments', 'user', 'replyTo.user', 'replyTo.attachments']);
        });

        broadcast(new MessageSent($message));

        $room->markReadUpTo($user->id, $message->id);
        $this->broadcastUnreadCountsForRoom($room->fresh(['users']));

        if ($wasFirstMessage) {
            $this->broadcastChatRoomCreated($room, $user->id);
        }

        return response()->json([
            'message' => [
                'id' => $message->id,
                'chat_room_id' => $message->chat_room_id,
                'user_id' => $callerUserId,
                'user_name' => $message->user?->name,
                'user_avatar_url' => $message->user?->avatarUrl(),
                'user_initial' => $message->user?->initial(),
                'body' => $message->body,
                'created_at' => $message->created_at?->toIso8601String(),
                'is_mine' => $callerUserId === (int) $user->id,
                'is_system' => false,
                'reply_to' => null,
                'attachments' => [],
            ],
        ]);
    }
}
