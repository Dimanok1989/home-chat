<?php

use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CallController;
use App\Http\Controllers\ChatAttachmentController;
use App\Http\Controllers\ChatPresenceController;
use App\Http\Controllers\ChatRoomController;
use App\Http\Controllers\ChatUploadController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\LinkPreviewImageController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\UserAvatarController;
use App\Http\Controllers\UserSearchController;
use App\Http\Controllers\UserSettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.submit');
    Route::get('/register/{token}', [InvitationController::class, 'showRegistrationForm'])->name('register.invite');
    Route::post('/register/{token}', [InvitationController::class, 'register'])->name('register.invite.submit');
});

Route::view('/privacy', 'privacy')->name('privacy');

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

Route::middleware('auth')->group(function () {
    Route::prefix('/api/admin/users')->middleware('can:manage-users')->group(function () {
        Route::get('/', [AdminUserController::class, 'index']);
        Route::get('/{user}', [AdminUserController::class, 'show'])->withTrashed();
        Route::post('/{user}/restore', [AdminUserController::class, 'restore'])->withTrashed();
        Route::put('/{user}/administrator', [AdminUserController::class, 'grantAdmin']);
        Route::delete('/{user}', [AdminUserController::class, 'destroy']);
    });

    Route::view('/chat', 'chat');
    Route::post('/api/invitations', [InvitationController::class, 'store']);
    Route::view('/chat/{room}', 'chat')->where('room', '[0-9]+');
    Route::view('/call', 'chat');
    Route::post('/api/chat/presence', ChatPresenceController::class);
    Route::get('/api/chat-rooms', [ChatRoomController::class, 'index']);
    Route::post('/api/chat-rooms/direct', [ChatRoomController::class, 'storeDirect']);
    Route::post('/api/chat-rooms/group', [ChatRoomController::class, 'storeGroup']);
    Route::get('/api/chat-rooms/{room}/members', [ChatRoomController::class, 'members']);
    Route::patch('/api/chat-rooms/{room}/group', [ChatRoomController::class, 'updateGroup']);
    Route::get('/api/chat-rooms/{room}/avatar', [ChatRoomController::class, 'showAvatar'])
        ->name('chat-rooms.avatar');
    Route::delete('/api/chat-rooms/{room}', [ChatRoomController::class, 'destroy']);
    Route::post('/api/chat-rooms/{room}/read', [ChatRoomController::class, 'markRead']);
    Route::get('/api/users/search', [UserSearchController::class, 'index']);
    Route::get('/api/users/{user}/avatar', [UserAvatarController::class, 'show'])
        ->withTrashed()->name('users.avatar');
    Route::patch('/api/settings', [UserSettingsController::class, 'update']);
    Route::get('/api/profile', [ProfileController::class, 'show']);
    Route::post('/api/profile', [ProfileController::class, 'update']);
    Route::get('/api/messages', [MessageController::class, 'index']);
    Route::post('/api/chat-rooms/{room}/system-messages', [MessageController::class, 'storeSystem']);
    Route::post('/api/messages', [MessageController::class, 'store']);
    Route::patch('/api/messages/{message}', [MessageController::class, 'update']);
    Route::delete('/api/messages/{message}', [MessageController::class, 'destroy']);
    Route::post('/api/chat/uploads', [ChatUploadController::class, 'store']);
    Route::post('/api/chat/uploads/{upload}', [ChatUploadController::class, 'append'])->whereUuid('upload');
    Route::get('/api/chat/files/{attachment}/download', [ChatAttachmentController::class, 'download'])
        ->name('chat.files.download');
    Route::get('/api/chat/files/{attachment}/audio', [ChatAttachmentController::class, 'audio'])
        ->name('chat.files.audio');
    Route::get('/api/chat/files/{attachment}/audio/neighbors', [ChatAttachmentController::class, 'audioNeighbors']);
    Route::get('/api/chat/files/{attachment}/video', [ChatAttachmentController::class, 'video'])
        ->name('chat.files.video');
    Route::get('/api/chat/files/{attachment}/{token}', [ChatAttachmentController::class, 'show'])
        ->name('chat.files.show');
    Route::get('/api/chat/link-previews/{linkPreview}/image/{token}', [LinkPreviewImageController::class, 'show'])
        ->name('chat.link-previews.image');
    Route::get('/api/call/ice', [CallController::class, 'ice']);
    Route::post('/api/call/signal', [CallController::class, 'signal']);
    Route::post('/api/call/history', [CallController::class, 'history']);
});
