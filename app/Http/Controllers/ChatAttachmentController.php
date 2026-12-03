<?php

namespace App\Http\Controllers;

use App\Models\MessageAttachment;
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

        return response()->file($this->accessiblePath($request, $attachment), [
            'Content-Type' => $attachment->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ])->setPrivate();
    }

    public function download(Request $request, MessageAttachment $attachment): BinaryFileResponse
    {
        $name = $attachment->original_name;
        $fallback = str_replace(['%', '/', chr(92)], '', Str::ascii($name));

        return response()->file($this->accessiblePath($request, $attachment), [
            'Content-Type' => 'application/octet-stream',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ])->setPrivate()->setContentDisposition('attachment', $name, $fallback ?: 'download');
    }

    private function accessiblePath(Request $request, MessageAttachment $attachment): string
    {
        $message = $attachment->message;
        $room = $message?->chatRoom;
        $user = $request->user();

        abort_unless($room !== null && $room->isAccessibleBy($user), 404);

        $clearedAt = $room->clearedAtForUser($user->id);
        abort_if($clearedAt !== null && $message->created_at <= $clearedAt, 404);

        $disk = Storage::disk($attachment->disk);
        abort_unless($disk->exists($attachment->path), 404);

        return $disk->path($attachment->path);
    }
}
