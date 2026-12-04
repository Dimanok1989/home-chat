<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UserSettingsController extends Controller
{
    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'theme_mode' => ['required', 'string', Rule::in(['dark', 'light', 'system'])],
        ]);

        $user = $request->user();
        $user->theme_mode = $validated['theme_mode'];
        $user->save();

        return response()->json(['theme_mode' => $user->theme_mode]);
    }
}
