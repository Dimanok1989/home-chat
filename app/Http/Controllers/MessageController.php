<?php

namespace App\Http\Controllers;

use App\Events\MessageDeleted;
use App\Events\MessageEdited;
use App\Events\MessageSent;
use App\Jobs\FetchLinkPreview;
use App\Models\ChatRoom;
use App\Models\ChatUpload;
use App\Models\Message;
use App\Models\MessageAttachment;
use App\Models\User;
use App\Support\BroadcastsChatRoomCreated;
use App\Support\BroadcastsUnreadCount;
use App\Support\MessageUrlExtractor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MessageController extends Controller
{
    use BroadcastsChatRoomCreated;
    use BroadcastsUnreadCount;

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = Auth::user();
        $room = $this->resolveAccessibleRoom($request);
        $room->ensureMembership($user->id);
        $clearedAt = $room->clearedAtForUser($user->id);

        $currentUserId = $user->id;
        $limit = min(max((int) $request->query('limit', 40), 1), 100);
        $beforeId = $request->query('before_id');
        $context = $request->query('context');

        if ($context === 'unread') {
            return $this->indexWithUnreadContext($room, $user, $clearedAt, $limit);
        }

        $query = Message::query()
            ->where('chat_room_id', $room->id);

        if ($clearedAt !== null) {
            $query->where('created_at', '>', $clearedAt);
        }

        if ($beforeId !== null && $beforeId !== '') {
            $query->where('id', '<', (int) $beforeId);
        }

        $pageIds = (clone $query)
            ->orderByDesc('id')
            ->limit($limit + 1)
            ->pluck('id');

        $hasMore = $pageIds->count() > $limit;

        if ($hasMore) {
            $pageIds = $pageIds->take($limit);
        }

        $messages = Message::query()
            ->whereIn('id', $pageIds)
            ->with(['attachments', 'user', 'replyTo.user', 'replyTo.attachments', 'linkPreview'])
            ->orderBy('id')
            ->get()
            ->map(fn (Message $message) => $this->formatMessage($message, $currentUserId));

        return response()->json([
            'messages' => $messages,
            'has_more' => $hasMore,
            'last_read_message_id_by_others' => $room->lastReadMessageIdByOthers($user->id),
            'last_read_message_id' => $room->lastReadMessageIdFor($user->id),
            'first_unread_message_id' => $room->firstUnreadMessageIdFor($user->id),
            'unread_count' => $room->unreadCountFor($user->id),
        ]);
    }

    /**
     * @return JsonResponse
     */
    private function indexWithUnreadContext(
        ChatRoom $room,
        User $user,
        ?\Illuminate\Support\Carbon $clearedAt,
        int $contextLimit,
    ): JsonResponse {
        $currentUserId = $user->id;
        $lastReadId = $room->lastReadMessageIdFor($user->id) ?? 0;

        $baseQuery = Message::query()->where('chat_room_id', $room->id);

        if ($clearedAt !== null) {
            $baseQuery->where('created_at', '>', $clearedAt);
        }

        $unreadIds = (clone $baseQuery)
            ->where('id', '>', $lastReadId)
            ->orderBy('id')
            ->pluck('id');

        $readContextIds = (clone $baseQuery)
            ->where('id', '<=', $lastReadId)
            ->orderByDesc('id')
            ->limit($contextLimit + 1)
            ->pluck('id');

        $hasMore = $readContextIds->count() > $contextLimit;

        if ($hasMore) {
            $readContextIds = $readContextIds->take($contextLimit);
        }

        $allIds = $readContextIds->merge($unreadIds)->unique()->sort()->values();

        $messages = Message::query()
            ->whereIn('id', $allIds)
            ->with(['attachments', 'user', 'replyTo.user', 'replyTo.attachments', 'linkPreview'])
            ->orderBy('id')
            ->get()
            ->map(fn (Message $message) => $this->formatMessage($message, $currentUserId));

        return response()->json([
            'messages' => $messages,
            'has_more' => $hasMore,
            'last_read_message_id_by_others' => $room->lastReadMessageIdByOthers($user->id),
            'last_read_message_id' => $lastReadId > 0 ? $lastReadId : null,
            'first_unread_message_id' => $room->firstUnreadMessageIdFor($user->id),
            'unread_count' => $room->unreadCountFor($user->id),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'room_id' => ['nullable', 'integer', 'exists:chat_rooms,id', 'required_without:user_id'],
            'user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->withoutTrashed(), 'required_without:room_id'],
            'body' => ['nullable', 'string', 'max:1000'],
            'image' => ['nullable', 'image', 'max:5120'],
            'upload_ids' => ['sometimes', 'array', 'list', 'max:'.ChatUpload::MAX_ATTACHMENTS],
            'upload_ids.*' => ['required', 'uuid', 'distinct:ignore_case'],
            'reply_to_id' => ['nullable', 'integer', 'exists:messages,id'],
        ]);

        /** @var User $user */
        $user = Auth::user();

        if (isset($validated['user_id'])) {
            $targetUserId = (int) $validated['user_id'];

            if ($targetUserId === $user->id) {
                throw ValidationException::withMessages([
                    'user_id' => ['Нельзя создать диалог с самим собой.'],
                ]);
            }

            $room = ChatRoom::findOrCreateDirect($user->id, $targetUserId);
        } else {
            $room = ChatRoom::query()->findOrFail((int) $validated['room_id']);
        }

        if (! $room->isAccessibleBy($user)) {
            if (isset($validated['user_id'])) {
                $room->users()->syncWithoutDetaching([$user->id, (int) $validated['user_id']]);
            }
        }

        if (! $room->isAccessibleBy($user)) {
            abort(403, 'Нет доступа к этому чату.');
        }

        $body = isset($validated['body']) ? trim($validated['body']) : '';
        $hasImage = $request->hasFile('image');

        $uploadIds = $validated['upload_ids'] ?? [];

        if ($body === '' && ! $hasImage && $uploadIds === []) {
            throw ValidationException::withMessages([
                'body' => ['Укажите текст сообщения или прикрепите файл.'],
            ]);
        }

        $replyToId = isset($validated['reply_to_id']) ? (int) $validated['reply_to_id'] : null;

        if ($replyToId !== null) {
            $replyTo = Message::query()->find($replyToId);
            $clearedAt = $room->clearedAtForUser($user->id);

            if ($replyTo === null
                || $replyTo->chat_room_id !== $room->id
                || $replyTo->user_id === null
                || ($clearedAt !== null && $replyTo->created_at <= $clearedAt)) {
                throw ValidationException::withMessages([
                    'reply_to_id' => ['Нельзя ответить на это сообщение.'],
                ]);
            }
        }

        $currentUserId = $user->id;
        $wasFirstMessage = $room->last_message_at === null;

        $message = DB::transaction(function () use ($body, $hasImage, $request, $currentUserId, $room, $replyToId, $uploadIds) {
            if ($room->type === ChatRoom::TYPE_GROUP) {
                ChatRoom::query()->lockForUpdate()->findOrFail($room->id);
                abort_unless($room->users()->whereKey($currentUserId)->exists(), 403);
            }

            $room->ensureCanSendToDirectPeer($currentUserId);

            $message = Message::query()->create([
                'user_id' => $currentUserId,
                'chat_room_id' => $room->id,
                'reply_to_id' => $replyToId,
                'body' => $body !== '' ? $body : null,
            ]);

            $this->attachUploads($message, $currentUserId, $uploadIds);

            if ($hasImage) {
                $file = $request->file('image');
                $extension = $file->guessExtension() ?? 'jpg';
                $path = $file->storeAs(
                    'chat/attachments',
                    Str::uuid().'.'.$extension,
                    'local',
                );

                abort_unless($path, 507, 'Не удалось сохранить изображение.');

                $message->attachments()->create([
                    'disk' => 'local',
                    'path' => $path,
                    'original_name' => $file->getClientOriginalName(),
                    'mime_type' => $file->getMimeType() ?? 'image/jpeg',
                    'size' => $file->getSize(),
                    'access_token' => Str::random(64),
                    'token_expires_at' => now()->addHours(24),
                ]);
            }

            $room->update(['last_message_at' => $message->created_at]);

            return $message->load(['attachments', 'user', 'replyTo.user', 'replyTo.attachments', 'linkPreview']);
        });

        broadcast(new MessageSent($message));

        if (
            $message->attachments->isEmpty()
            && MessageUrlExtractor::singleUrl($message->body) !== null
        ) {
            FetchLinkPreview::dispatch($message->id);
        }

        $room->markReadUpTo($currentUserId, $message->id);
        $this->broadcastUnreadCountsForRoom($room->fresh(['users']));

        if ($wasFirstMessage) {
            $this->broadcastChatRoomCreated($room, $currentUserId);
        }

        $response = [
            'message' => $this->formatMessage($message, $currentUserId),
        ];

        if (isset($validated['user_id'])) {
            $room->load(['users']);
            $response['room'] = $room->toApiArray($user);
        }

        return response()->json($response, 201);
    }

    public function storeSystem(Request $request, ChatRoom $room): JsonResponse
    {
        abort_unless($room->canSendSystemMessage($request->user()), 403);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:1000'],
        ]);

        $message = DB::transaction(function () use ($room, $validated) {
            $message = $room->messages()->create([
                'user_id' => null,
                'body' => $validated['body'],
            ]);

            $room->update(['last_message_at' => $message->created_at]);

            return $message;
        });

        try {
            broadcast(new MessageSent($message));
        } catch (\Throwable $exception) {
            report($exception);
        }

        return response()->json(['message' => $this->formatMessage($message, $request->user()->id)], 201);
    }

    public function update(Request $request, Message $message): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'body' => ['present', 'nullable', 'string', 'max:1000'],
        ]);
        $body = trim($validated['body'] ?? '');
        $body = $body === '' ? null : $body;

        [$message, $changed, $urlChanged] = DB::transaction(function () use ($message, $user, $body) {
            $message = Message::query()->lockForUpdate()->findOrFail($message->id);
            $room = $message->chatRoom;

            abort_unless($message->user_id === $user->id && $room?->isAccessibleBy($user), 403);

            $editedAt = now();
            abort_if(
                $editedAt->greaterThanOrEqualTo($message->created_at->copy()->addHour()),
                403,
                'Сообщение можно изменить в течение часа после отправки.',
            );

            if ($body === null && ! $message->attachments()->exists()) {
                throw ValidationException::withMessages([
                    'body' => ['Укажите текст сообщения.'],
                ]);
            }

            if ($message->body === $body) {
                return [$message, false, false];
            }

            DB::table('message_edits')->insert([
                'message_id' => $message->id,
                'previous_body' => $message->body,
                'created_at' => $editedAt,
            ]);

            $urlChanged = MessageUrlExtractor::singleUrl($message->body) !== MessageUrlExtractor::singleUrl($body);
            $message->body = $body;
            $message->edited_at = $editedAt;
            if ($urlChanged) {
                $message->link_preview_id = null;
            }
            $message->save();

            return [$message, true, $urlChanged];
        });

        $event = new MessageEdited($message);

        if ($changed) {
            try {
                broadcast($event);
            } catch (\Throwable $exception) {
                report($exception);
            }

            if ($urlChanged && $message->attachments->isEmpty() && MessageUrlExtractor::singleUrl($body) !== null) {
                FetchLinkPreview::dispatch($message->id);
            }
        }

        return response()->json(['message' => $event->broadcastWith()]);
    }

    public function destroy(Message $message): JsonResponse
    {
        /** @var User $user */
        $user = Auth::user();

        $room = $message->chatRoom;

        abort_unless($room !== null && $room->isAccessibleBy($user), 403);
        abort_unless(
            $message->user_id === $user->id
                || ($message->user_id === null && $room->canEditRoomSettings($user)),
            403,
        );

        $messageId = $message->id;
        $roomId = $room->id;
        $message->delete();

        $lastMessage = Message::query()
            ->where('chat_room_id', $roomId)
            ->with(['attachments', 'user', 'linkPreview'])
            ->latest('id')
            ->first();

        $lastMessageAt = $lastMessage?->created_at ?? $room->created_at;
        $room->update(['last_message_at' => $lastMessageAt]);

        $lastMessagePayload = $lastMessage ? Message::previewPayload($lastMessage) : null;
        $lastMessageAtIso = $lastMessageAt->toIso8601String();

        broadcast(new MessageDeleted($messageId, $roomId, $lastMessagePayload, $lastMessageAtIso));

        return response()->json([
            'id' => $messageId,
            'chat_room_id' => $roomId,
            'last_message' => $lastMessagePayload,
            'last_message_at' => $lastMessageAtIso,
        ]);
    }

    private function resolveAccessibleRoom(Request $request): ChatRoom
    {
        $request->validate([
            'room_id' => ['required', 'integer', 'exists:chat_rooms,id'],
        ]);

        /** @var User $user */
        $user = Auth::user();
        $room = ChatRoom::query()->findOrFail((int) $request->query('room_id'));

        if (! $room->isAccessibleBy($user)) {
            abort(403);
        }

        return $room;
    }

    /**
     * @return array<string, mixed>
     */
    private function formatMessage(Message $message, ?int $currentUserId): array
    {
        $userName = $message->user?->name;
        $isMine = $currentUserId !== null && $message->user_id === $currentUserId;

        return [
            'id' => $message->id,
            'chat_room_id' => $message->chat_room_id,
            'user_id' => $message->user_id,
            'user_name' => $userName,
            'user_avatar_url' => $message->user?->avatarUrl(),
            'user_initial' => $message->user?->initial(),
            'body' => $message->body,
            'created_at' => $message->created_at?->toIso8601String(),
            'edited_at' => $message->edited_at?->toIso8601String(),
            'is_mine' => $isMine,
            'first_read_at' => $isMine ? $message->first_read_at?->toIso8601String() : null,
            'is_system' => $userName === null,
            'reply_to' => $message->replyToPayload(),
            'attachments' => $message->attachments->map(
                fn (MessageAttachment $attachment) => $attachment->toApiArray(),
            )->values()->all(),
            'link_preview' => $message->linkPreview?->toApiArray(),
        ];
    }

    private function attachUploads(Message $message, int $userId, array $ids): void
    {
        if ($ids === []) {
            return;
        }

        $uploads = ChatUpload::query()->where('user_id', $userId)
            ->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $disk = Storage::disk('local');

        foreach ($ids as $id) {
            $upload = $uploads->get($id);

            if ($upload === null || $upload->expires_at->isPast() || ! $disk->exists($upload->path())) {
                throw ValidationException::withMessages(['upload_ids' => 'Загрузка файла недоступна.']);
            }

            $path = $disk->path($upload->path());
            $stream = fopen($path, 'rb');
            abort_unless($stream, 422, 'Загрузка файла недоступна.');

            try {
                abort_unless(flock($stream, LOCK_SH), 503);
                if (fstat($stream)['size'] !== $upload->size) {
                    throw ValidationException::withMessages(['upload_ids' => 'Файл ещё не загружен полностью.']);
                }

                $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
            } finally {
                fclose($stream);
            }

            // Keep the completed file in place so a database rollback leaves it available for retry.
            $message->attachments()->create([
                'disk' => 'local',
                'path' => $upload->path(),
                'original_name' => $upload->original_name,
                'mime_type' => $mime ?: 'application/octet-stream',
                'size' => $upload->size,
                'access_token' => Str::random(64),
                'token_expires_at' => now()->addDay(),
            ]);

            $upload->delete();
        }
    }
}
