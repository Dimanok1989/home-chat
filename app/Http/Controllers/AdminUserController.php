<?php

namespace App\Http\Controllers;

use App\Events\UserAdminGranted;
use App\Events\UserDeleted;
use App\Events\UserRestored;
use App\Models\ChatRoom;
use App\Models\Message;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AdminUserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'deleted' => ['sometimes', 'boolean'],
        ]);
        $search = trim($validated['q'] ?? '');
        $pattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';

        $users = User::query()
            ->when($request->boolean('deleted'), fn ($query) => $query->onlyTrashed())
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->whereRaw("LOWER(name) LIKE LOWER(?) ESCAPE '!'", [$pattern])
                ->orWhereRaw("LOWER(username) LIKE LOWER(?) ESCAPE '!'", [$pattern])))
            ->orderBy('name')
            ->orderBy('id')
            ->simplePaginate(30)
            ->through(fn (User $user) => $this->profile($user));

        return response()->json([
            'users' => $users->items(),
            'has_more' => $users->hasMorePages(),
        ]);
    }

    public function show(User $user): JsonResponse
    {
        return response()->json(['user' => [
            ...$this->profile($user),
            'created_at' => $user->created_at?->toIso8601String(),
            'last_seen_at' => $user->last_seen_at?->toIso8601String(),
            'messages_count' => Message::query()->where('user_id', $user->id)->count(),
            'groups_count' => $user->chatRooms()->where('type', ChatRoom::TYPE_GROUP)->count(),
            'direct_chats_count' => $user->chatRooms()->where('type', ChatRoom::TYPE_DIRECT)
                ->whereNotNull('last_message_at')->count(),
        ]]);
    }

    public function destroy(Request $request, User $user): Response
    {
        abort_if($request->user()->is($user), 403, 'Нельзя удалить свой аккаунт.');

        $user->delete();
        rescue(fn () => event(new UserDeleted($user->id)));

        return response()->noContent();
    }

    public function restore(User $user): Response
    {
        if ($user->trashed()) {
            $user->restore();
            rescue(fn () => event(new UserRestored($user->id)));
        }

        return response()->noContent();
    }

    public function grantAdmin(User $user): Response
    {
        $activeUser = User::query()->whereKey($user->id);
        $updated = (clone $activeUser)->where('is_admin', false)->update(['is_admin' => true]);

        if ($updated) {
            rescue(fn () => event(new UserAdminGranted($user->id)));
        } else {
            abort_unless($activeUser->exists(), 404);
        }

        return response()->noContent();
    }

    private function profile(User $user): array
    {
        return [
            ...$user->toPeerPayload(),
            'username' => $user->username,
            'is_admin' => (bool) $user->is_admin,
            'is_deleted' => $user->trashed(),
        ];
    }
}
