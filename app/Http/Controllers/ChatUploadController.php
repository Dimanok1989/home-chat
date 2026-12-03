<?php

namespace App\Http\Controllers;

use App\Models\ChatUpload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ChatUploadController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', 'not_regex:/[[:cntrl:]\/]/u'],
            'size' => ['required', 'integer', 'min:0', 'max:'.ChatUpload::MAX_SIZE],
        ]);

        abort_if(str_contains($data['name'], chr(92)), 422, 'Недопустимое имя файла.');

        $upload = ChatUpload::create([
            'user_id' => $request->user()->id,
            'original_name' => $data['name'],
            'size' => $data['size'],
            'expires_at' => now()->addDay(),
        ]);

        $disk = Storage::disk('local');
        abort_unless($disk->put($upload->path(), ''), 507, 'Не удалось создать файл.');

        return response()->json(['id' => $upload->id, 'chunk_size' => ChatUpload::CHUNK_SIZE], 201);
    }

    public function append(Request $request, ChatUpload $upload): JsonResponse
    {
        abort_unless((int) $upload->user_id === $request->user()->id, 404);
        abort_if($upload->expires_at->isPast(), 410, 'Срок загрузки истёк.');

        $data = $request->validate([
            'offset' => ['required', 'integer', 'min:0', 'max:'.$upload->size],
            'chunk' => ['required', 'file', 'max:'.(ChatUpload::CHUNK_SIZE / 1024)],
        ]);

        $offset = (int) $data['offset'];
        $length = $data['chunk']->getSize();
        $end = $offset + $length;

        abort_unless(
            $offset % ChatUpload::CHUNK_SIZE === 0
            && $length > 0
            && $length === min(ChatUpload::CHUNK_SIZE, $upload->size - $offset),
            422,
            'Некорректный размер части файла.',
        );

        $target = fopen(Storage::disk('local')->path($upload->path()), 'r+b');
        abort_unless($target, 404);

        try {
            abort_unless(flock($target, LOCK_EX), 503);
            $size = fstat($target)['size'];

            // An acknowledged part is immutable, including when its response was lost.
            if ($end <= $size) {
                return response()->json(['offset' => $size]);
            }

            // Recover from a worker that stopped during the preceding write.
            abort_if($size < $offset, 409, 'Нарушен порядок загрузки частей.');
            if ($size > $offset) {
                abort_unless(ftruncate($target, $offset), 507);
            }

            $source = fopen($data['chunk']->getPathname(), 'rb');
            abort_unless($source, 500);

            try {
                abort_unless(fseek($target, $offset) === 0, 507);
                if (stream_copy_to_stream($source, $target, $length) !== $length || ! fflush($target)) {
                    ftruncate($target, $offset);
                    abort(507, 'Не удалось записать часть файла.');
                }
            } finally {
                fclose($source);
            }

            return response()->json(['offset' => $end]);
        } finally {
            fclose($target);
        }
    }
}
