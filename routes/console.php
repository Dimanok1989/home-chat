<?php

use App\Models\ChatUpload;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('chat:prune-uploads', function () {
    ChatUpload::query()->where('expires_at', '<=', now())->eachById(function ($expired) {
        DB::transaction(function () use ($expired) {
            $upload = ChatUpload::query()->lockForUpdate()->find($expired->id);

            if ($upload !== null && Storage::disk('local')->delete($upload->path())) {
                $upload->delete();
            }
        });
    });
})->purpose('Remove expired unfinished chat uploads')->hourly();
