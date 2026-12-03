<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class MessageAttachment extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'message_id',
        'disk',
        'path',
        'original_name',
        'mime_type',
        'size',
        'access_token',
        'token_expires_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'token_expires_at' => 'datetime',
            'size' => 'integer',
        ];
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    public function refreshAccessToken(int $ttlHours = 24): void
    {
        $this->access_token = Str::random(64);
        $this->token_expires_at = now()->addHours($ttlHours);
        $this->save();
    }

    public function ensureValidToken(int $ttlHours = 24): void
    {
        if ($this->token_expires_at === null || $this->token_expires_at->isPast()) {
            $this->refreshAccessToken($ttlHours);
        }
    }

    public function isImage(): bool
    {
        return in_array($this->mime_type, [
            'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/bmp', 'image/avif',
        ], true);
    }

    public function toApiArray(): array
    {
        $isImage = $this->isImage();

        if ($isImage) {
            $this->ensureValidToken();
        }

        $downloadUrl = route('chat.files.download', $this);

        return [
            'id' => $this->id,
            'url' => $isImage ? $this->url() : $downloadUrl,
            'download_url' => $downloadUrl,
            'mime_type' => $this->mime_type,
            'is_image' => $isImage,
            'original_name' => $this->original_name,
            'size' => $this->size,
            'message_id' => $this->message_id,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    public function url(): string
    {
        return url("/api/chat/files/{$this->id}/{$this->access_token}");
    }
}
