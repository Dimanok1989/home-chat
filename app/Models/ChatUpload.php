<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ChatUpload extends Model
{
    use HasUuids;

    // Leave room for multipart headers under the default 1 MiB nginx limit.
    public const CHUNK_SIZE = 960 * 1024;

    public const MAX_SIZE = 2 * 1024 * 1024 * 1024;

    public const MAX_ATTACHMENTS = 10;

    public $timestamps = false;

    protected $fillable = ['user_id', 'original_name', 'size', 'expires_at'];

    protected function casts(): array
    {
        return ['size' => 'integer', 'expires_at' => 'datetime'];
    }

    public function path(): string
    {
        return 'chat/uploads/'.$this->id;
    }
}
