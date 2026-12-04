<?php

namespace App\Http\Controllers;

use App\Events\ChatRoomCreated;
use App\Events\ChatRoomRemoved;
use App\Events\GroupSettingsUpdated;
use App\Models\ChatRoom;
use App\Models\User;
use App\Support\BroadcastsChatRoomCreated;
use App\Support\BroadcastsUnreadCount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ChatRoomController extends Controller
{
    use BroadcastsChatRoomCreated;
    use BroadcastsUnreadCount;

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = Auth::user();

        $rooms = ChatRoom::query()
            ->forUser($user->id)
            ->visibleForUser($user->id)
            ->with(['users'])
            ->orderByRaw('COALESCE(last_message_at, created_at) DESC')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'rooms' => $rooms->map(fn (ChatRoom $room) => $room->toApiArray($user))->values()->all(),
        ]);
    }

    public function members(Request $request, ChatRoom $room): JsonResponse
    {
        abort_unless($room->isAccessibleBy($request->user()), 403);

        $validated = $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $search = trim($validated['search'] ?? '');
        $members = $room->users()
            ->when($search !== '', fn ($query) => $query->whereLike('users.name', '%'.$search.'%'))
            ->orderByRaw('CASE WHEN users.last_seen_at IS NULL THEN 1 ELSE 0 END')
            ->orderByDesc('users.last_seen_at')
            ->orderByDesc('users.updated_at')
            ->orderByDesc('users.id')
            ->limit(40)
            ->get();

        return response()->json([
            'members' => $members->map(fn (User $member) => [
                ...$member->toPeerPayload(),
                'last_seen_at' => $member->last_seen_at?->toISOString(),
            ]),
        ]);
    }

    public function storeDirect(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')->withoutTrashed()],
        ]);

        /** @var User $user */
        $user = Auth::user();
        $targetUserId = (int) $validated['user_id'];

        if ($targetUserId === $user->id) {
            throw ValidationException::withMessages([
                'user_id' => ['Нельзя создать диалог с самим собой.'],
            ]);
        }

        $hash = ChatRoom::directHash($user->id, $targetUserId);
        $room = ChatRoom::query()->where('direct_hash', $hash)->first();

        if ($room === null || $room->last_message_at === null) {
            return response()->json([
                'message' => 'Диалог не найден.',
            ], 404);
        }

        if (! $room->isAccessibleBy($user)) {
            $room->users()->syncWithoutDetaching([$user->id, $targetUserId]);
        }

        if (! $room->isAccessibleBy($user)) {
            abort(403, 'Нет доступа к этому чату.');
        }

        $room->load([
            'users',
            'messages' => fn ($query) => $query
                ->with(['attachments', 'user'])
                ->latest('id')
                ->limit(1),
        ]);

        return response()->json([
            'room' => $room->toApiArray($user),
        ], 201);
    }

    public function storeGroup(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'user_ids' => ['required', 'array', 'min:1'],
            'user_ids.*' => ['integer', Rule::exists('users', 'id')->withoutTrashed(), 'distinct'],
        ]);

        /** @var User $user */
        $user = Auth::user();

        $memberIds = collect($validated['user_ids'])
            ->map(fn ($id) => (int) $id)
            ->reject(fn (int $id) => $id === $user->id)
            ->values()
            ->all();

        if ($memberIds === []) {
            throw ValidationException::withMessages([
                'user_ids' => ['Добавьте хотя бы одного участника кроме себя.'],
            ]);
        }

        $room = ChatRoom::createGroup($validated['name'], $memberIds, $user->id);
        $room->load([
            'users',
            'messages' => fn ($query) => $query
                ->with(['attachments', 'user'])
                ->latest('id')
                ->limit(1),
        ]);

        $this->broadcastChatRoomCreated($room, $user->id);

        return response()->json([
            'room' => $room->toApiArray($user),
        ], 201);
    }

    public function updateGroup(Request $request, ChatRoom $room): JsonResponse
    {
        abort_unless($room->canEditRoomSettings($request->user()), 403);

        $canChangeMembers = $room->type === ChatRoom::TYPE_GROUP;
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:2048'],
            'remove_avatar' => ['nullable', 'boolean'],
            'add_user_ids' => $canChangeMembers ? ['sometimes', 'array', 'list'] : ['prohibited'],
            'add_user_ids.*' => ['required', 'integer', 'distinct', Rule::exists('users', 'id')->withoutTrashed()],
            'remove_user_ids' => $canChangeMembers ? ['sometimes', 'array', 'list'] : ['prohibited'],
            'remove_user_ids.*' => ['required', 'integer', 'distinct'],
        ]);

        $removeIds = array_map('intval', $validated['remove_user_ids'] ?? []);
        if (in_array((int) $room->creator_id, $removeIds, true)) {
            throw ValidationException::withMessages([
                'remove_user_ids' => ['Владельца нельзя удалить из группы.'],
            ]);
        }

        $disk = Storage::disk('local');
        $newAvatar = null;

        if ($request->hasFile('avatar')) {
            $newAvatar = $request->file('avatar')->store('group-avatars', 'local');
            abort_if($newAvatar === false, 500, 'Не удалось сохранить фото группы.');
        }

        try {
            [$room, $previousAvatar, $added, $removed] = DB::transaction(function () use ($room, $validated, $request, $newAvatar, $removeIds) {
                $group = ChatRoom::query()->lockForUpdate()->findOrFail($room->id);
                abort_unless($group->canEditRoomSettings($request->user()), 403);
                $previousAvatar = $group->avatar_path;
                $group->name = $validated['name'];
                $group->description = $validated['description'] ?? null;
                $group->avatar_path = $newAvatar ?? ($request->boolean('remove_avatar') ? null : $previousAvatar);
                $group->save();

                if ($group->type === ChatRoom::TYPE_GLOBAL) {
                    return [$group, $previousAvatar, [], []];
                }

                $addIds = array_map('intval', $validated['add_user_ids'] ?? []);
                $removed = array_intersect($group->memberUserIds(), $removeIds);
                $group->users()->detach($removed);
                $added = $group->users()->syncWithoutDetaching(array_diff($addIds, $removeIds))['attached'];

                return [$group->load('users'), $previousAvatar, $added, $removed];
            });
        } catch (\Throwable $exception) {
            if ($newAvatar !== null) {
                $disk->delete($newAvatar);
            }

            throw $exception;
        }

        if ($previousAvatar && $previousAvatar !== $room->avatar_path) {
            $disk->delete($previousAvatar);
        }

        try {
            foreach ($removed as $userId) {
                broadcast(new ChatRoomRemoved($room->id, $userId));
            }

            foreach ($room->users->whereIn('id', $added) as $member) {
                broadcast(new ChatRoomCreated($room, $member));
            }

            broadcast(new GroupSettingsUpdated($room));
        } catch (\Throwable $exception) {
            report($exception);
        }

        return response()->json(['room' => $room->groupSettings()]);
    }

    public function showAvatar(Request $request, ChatRoom $room): BinaryFileResponse
    {
        abort_unless($room->hasRoomSettings() && $room->isAccessibleBy($request->user()), 403);

        $disk = Storage::disk('local');
        abort_unless($room->avatar_path && $disk->exists($room->avatar_path), 404);

        return response()->file($disk->path($room->avatar_path), [
            'Cache-Control' => 'private, no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(ChatRoom $room): JsonResponse
    {
        /** @var User $user */
        $user = Auth::user();

        if ($room->type !== ChatRoom::TYPE_DIRECT) {
            abort(403, 'Можно удалить только личную беседу.');
        }

        if (! $room->isAccessibleBy($user)) {
            abort(403);
        }

        $room->users()->updateExistingPivot($user->id, [
            'cleared_at' => now(),
        ]);

        return response()->json([
            'id' => $room->id,
        ]);
    }

    public function markRead(Request $request, ChatRoom $room): JsonResponse
    {
        /** @var User $user */
        $user = Auth::user();

        if (! $room->isAccessibleBy($user)) {
            abort(403);
        }

        $validated = $request->validate([
            'last_read_message_id' => ['required', 'integer', 'min:1'],
        ]);

        $messageId = (int) $validated['last_read_message_id'];

        $message = \App\Models\Message::query()
            ->where('id', $messageId)
            ->where('chat_room_id', $room->id)
            ->first();

        if ($message === null) {
            throw ValidationException::withMessages([
                'last_read_message_id' => ['Сообщение не найдено в этом чате.'],
            ]);
        }

        $room->markReadUpTo($user->id, $messageId);

        $unreadCount = $room->unreadCountFor($user->id);

        $this->broadcastUnreadCountForUser($room, $user);

        return response()->json([
            'chat_room_id' => $room->id,
            'last_read_message_id' => $room->lastReadMessageIdFor($user->id),
            'unread_count' => $unreadCount,
        ]);
    }
}
