<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChatPresenceController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate(['peer_id' => ['nullable', 'integer', 'min:1']]);
        $now = now();

        User::query()->toBase()
            ->where('id', $request->user()->id)
            ->where(fn ($query) => $query->whereNull('last_seen_at')->orWhere('last_seen_at', '<', $now))
            ->update(['last_seen_at' => $now]);

        $peerId = $validated['peer_id'] ?? null;
        $lastSeen = $peerId ? User::find($peerId, ['id', 'last_seen_at'])?->last_seen_at : null;

        return response()->json([
            'online' => $lastSeen !== null && $lastSeen->greaterThan($now->copy()->subSeconds(60)),
            'last_seen_at' => $lastSeen?->toISOString(),
        ]);
    }
}
