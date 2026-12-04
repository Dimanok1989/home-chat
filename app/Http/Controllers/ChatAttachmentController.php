<?php

namespace App\Http\Controllers;

use App\Models\ChatRoom;
use App\Models\MessageAttachment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ChatAttachmentController extends Controller
{
    public function show(Request $request, MessageAttachment $attachment, string $token): BinaryFileResponse
    {
        abort_unless($attachment->isImage() && hash_equals($attachment->access_token, $token), 403);
        abort_if($attachment->token_expires_at === null || $attachment->token_expires_at->isPast(), 403, 'Ссылка на файл истекла');

        return $this->serve($request, $attachment, $attachment->mime_type);
    }

    public function audio(Request $request, MessageAttachment $attachment): BinaryFileResponse
    {
        $mime = $attachment->playbackMimeType();
        abort_if($mime === null, 404);

        return $this->serve($request, $attachment, $mime);
    }

    public function video(Request $request, MessageAttachment $attachment): BinaryFileResponse
    {
        abort_unless($attachment->isVideo(), 404);

        return $this->serve($request, $attachment, $attachment->mime_type);
    }

    public function audioNeighbors(Request $request, MessageAttachment $attachment): JsonResponse
    {
        abort_if($attachment->playbackMimeType() === null, 404);
        $room = $this->accessibleRoom($request, $attachment);
        $clearedAt = $room->clearedAtForUser($request->user()->id);

        $query = MessageAttachment::query()
            ->whereIn('mime_type', array_keys(MessageAttachment::PLAYBACK_TYPES))
            ->whereHas('message', function ($query) use ($room, $clearedAt) {
                $query->where('chat_room_id', $room->id)
                    ->when($clearedAt !== null, fn ($query) => $query->where('created_at', '>', $clearedAt));
            });

        $neighbors = [];
        foreach (['previous' => ['<', 'desc'], 'next' => ['>', 'asc']] as $name => [$comparison, $order]) {
            $neighbors[$name] = (clone $query)
                ->where(function ($query) use ($attachment, $comparison) {
                    $query->where('message_id', $comparison, $attachment->message_id)
                        ->orWhere(fn ($query) => $query->where('message_id', $attachment->message_id)
                            ->where('id', $comparison, $attachment->id));
                })
                ->orderBy('message_id', $order)->orderBy('id', $order)->first()?->toApiArray();
        }

        return response()->json($neighbors);
    }

    public function download(Request $request, MessageAttachment $attachment): BinaryFileResponse
    {
        $name = $attachment->original_name;
        $fallback = str_replace(['%', '/', chr(92)], '', Str::ascii($name));

        return $this->serve($request, $attachment, 'application/octet-stream')
            ->setContentDisposition('attachment', $name, $fallback ?: 'download');
    }

    private function serve(Request $request, MessageAttachment $attachment, string $mime): BinaryFileResponse
    {
        return response()->file($this->accessiblePath($request, $attachment), [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ])->setPrivate();
    }

    private function accessiblePath(Request $request, MessageAttachment $attachment): string
    {
        $this->accessibleRoom($request, $attachment);

        $disk = Storage::disk($attachment->disk);
        abort_unless($disk->exists($attachment->path), 404);

        return $disk->path($attachment->path);
    }

    private function accessibleRoom(Request $request, MessageAttachment $attachment): ChatRoom
    {
        $message = $attachment->message;
        $room = $message?->chatRoom;
        $user = $request->user();

        abort_unless($room !== null && $room->isAccessibleBy($user), 404);

        $clearedAt = $room->clearedAtForUser($user->id);
        abort_if($clearedAt !== null && $message->created_at <= $clearedAt, 404);

        return $room;
    }
}
