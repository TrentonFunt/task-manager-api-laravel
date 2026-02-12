<?php

use App\Http\Controllers\ProjectController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;

// ──────────────────────────────────────────────
// Protected routes (require: Authorization: Bearer <token>)
// ──────────────────────────────────────────────
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', function (Request $request) {
        return $request->user();
    });

    // Hero endpoint: create project with nested tasks
    Route::post('/projects', [ProjectController::class, 'store']);

    // Read endpoints: list + detail (cached)
    Route::get('/projects', [ProjectController::class, 'index']);
    Route::get('/projects/{project}', [ProjectController::class, 'show']);
});

// ──────────────────────────────────────────────
// Dev-only: issue a token for testing in Postman
// ──────────────────────────────────────────────
if (app()->environment('local')) {
    Route::post('/dev/token', function () {
        $user = User::firstOrCreate(
            ['email' => 'dev@example.com'],
            [
                'name'     => 'Dev User',
                'password' => Hash::make('password'),
            ]
        );

        // Revoke old tokens so we start fresh each time
        $user->tokens()->delete();

        $token = $user->createToken('dev-token')->plainTextToken;

        return response()->json([
            'message' => 'Dev token created',
            'token'   => $token,
            'usage'   => 'Add header → Authorization: Bearer ' . $token,
        ]);
    });
}
