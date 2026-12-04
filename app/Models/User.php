<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'username', 'password', 'avatar_path'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'last_seen_at' => 'datetime',
            'is_admin' => 'boolean',
        ];
    }

    public function chatRooms(): BelongsToMany
    {
        return $this->belongsToMany(ChatRoom::class, 'chat_room_user')
            ->withPivot('cleared_at')
            ->withTimestamps();
    }

    public function displayName(): string
    {
        return $this->name ?? '';
    }

    public function initial(): string
    {
        $name = trim($this->name ?? '');

        if ($name === '') {
            return '?';
        }

        return mb_strtoupper(mb_substr($name, 0, 1));
    }

    public function avatarUrl(): ?string
    {
        if (! $this->avatar_path) {
            return null;
        }

        return route('users.avatar', ['user' => $this, 'v' => basename($this->avatar_path)]);
    }

    /**
     * @return array{id: int, display_name: string, has_avatar: bool, avatar_url: string|null, initial: string}
     */
    public function toPeerPayload(): array
    {
        return [
            'id' => $this->id,
            'display_name' => $this->displayName(),
            'has_avatar' => (bool) $this->avatar_path,
            'avatar_url' => $this->avatarUrl(),
            'initial' => $this->initial(),
        ];
    }
}
