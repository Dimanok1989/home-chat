<?php

namespace App\Http\Controllers;

use App\Events\MessageSent;
use App\Models\ChatRoom;
use App\Models\InvitationToken;
use App\Models\Message;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class InvitationController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $invitation = InvitationToken::query()->create([
            'token' => Str::random(64),
            'created_by' => $request->user()->id,
            'expires_at' => now()->addMinutes(15),
        ]);

        return response()->json([
            'invitation' => [
                'url' => route('register.invite', ['token' => $invitation->token]),
                'expires_at' => $invitation->expires_at->toIso8601String(),
            ],
        ], 201);
    }

    public function showRegistrationForm(string $token): Response|RedirectResponse
    {
        $invitation = InvitationToken::query()->where('token', $token)->first();

        if (! $invitation?->isValid()) {
            return $this->invalidInvitation();
        }

        return response()->view('register', ['token' => $token])
            ->header('Cache-Control', 'no-store')
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function register(Request $request, string $token): RedirectResponse
    {
        $invitation = InvitationToken::query()->where('token', $token)->first();

        if (! $invitation?->isValid()) {
            return $this->invalidInvitation();
        }

        $validated = $request->validate([
            'username' => ['required', 'string', 'max:255', 'unique:users,username'],
            'name' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'min:6', 'max:72', 'confirmed'],
            'avatar' => ['nullable', 'image', 'max:2048'],
        ]);

        $avatarPath = null;

        try {
            $user = DB::transaction(function () use ($request, $invitation, $validated, &$avatarPath) {
                $now = now();
                $claimed = InvitationToken::query()
                    ->whereKey($invitation->id)
                    ->whereNull('used_at')
                    ->where('expires_at', '>', $now)
                    ->update(['used_at' => $now]);

                if (! $claimed) {
                    return null;
                }

                if ($file = $request->file('avatar')) {
                    $avatarPath = $file->store('avatars', 'local');

                    if ($avatarPath === false) {
                        throw ValidationException::withMessages(['avatar' => 'Не удалось сохранить фото.']);
                    }
                }

                $user = User::query()->create([
                    'username' => $validated['username'],
                    'name' => $validated['name'],
                    'password' => $validated['password'],
                    'avatar_path' => $avatarPath,
                ]);

                $globalRooms = ChatRoom::query()->global()->withMax('messages', 'id')->get();

                foreach ($globalRooms as $room) {
                    $room->users()->attach($user->id, [
                        'last_read_message_id' => $room->messages_max_id,
                    ]);
                }

                return $user;
            });
        } catch (Throwable $exception) {
            if ($avatarPath) {
                Storage::disk('local')->delete($avatarPath);
            }

            throw $exception;
        }

        if (! $user) {
            return $this->invalidInvitation();
        }

        Auth::login($user);
        $request->session()->regenerate();

        $globalRoom = ChatRoom::query()->where('type', ChatRoom::TYPE_GLOBAL)->first();

        if ($globalRoom) {
            $message = Message::query()->create([
                'user_id' => null,
                'chat_room_id' => $globalRoom->id,
                'body' => 'Новый пользователь [['.$user->name.'|'.$user->id.']] зарегистрировался.',
            ]);

            rescue(fn () => MessageSent::dispatch($message));
        }

        return redirect('/chat');
    }

    private function invalidInvitation(): RedirectResponse
    {
        return redirect()->route('login')
            ->withErrors(['link' => 'Ссылка приглашения недействительна или истекла.']);
    }
}
