<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BlockController;
use App\Http\Controllers\CribbageController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\FriendController;
use App\Http\Controllers\GameController;
use App\Http\Controllers\GameMessageController;
use App\Http\Controllers\GameMoveController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\PlayerController;
use App\Http\Controllers\PreferenceController;
use App\Http\Controllers\ReportController;
use App\Http\Middleware\RecordApp;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:register');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');

    Route::middleware(['auth:sanctum', RecordApp::class])->group(function () {
        Route::get('me', [AuthController::class, 'me']);
        Route::delete('me', [AuthController::class, 'destroy'])->middleware('throttle:account-deletion');
        Route::delete('session', [AuthController::class, 'signOut']);
        Route::patch('me/preferences', [PreferenceController::class, 'update']);

        Route::post('devices', [DeviceController::class, 'store']);
        Route::delete('devices/{token}', [DeviceController::class, 'destroy']);

        Route::get('players/{player:username}', [PlayerController::class, 'show']);
        Route::post('players/{player:username}/report', [ReportController::class, 'store'])->middleware('throttle:reports');
        Route::post('players/{player:username}/block', [BlockController::class, 'store']);
        Route::delete('players/{player:username}/block', [BlockController::class, 'destroy']);
        Route::get('blocks', [BlockController::class, 'index']);

        Route::get('friends', [FriendController::class, 'index']);
        Route::post('friends', [FriendController::class, 'store']);
        Route::delete('friends/{friend}', [FriendController::class, 'destroy']);
        Route::post('invitations', [InvitationController::class, 'store'])->middleware('throttle:invitations');

        Route::get('games', [GameController::class, 'index'])->middleware('cache.headers:private;no_cache;etag');
        Route::post('games', [GameController::class, 'store'])->middleware('throttle:new-games');
        Route::get('games/{game}', [GameController::class, 'show'])->middleware('cache.headers:private;no_cache;etag');
        Route::get('games/{game}/head-to-head', [GameController::class, 'headToHead']);
        Route::delete('games/{game}', [GameController::class, 'destroy']);
        Route::post('games/{game}/invite', [GameController::class, 'invite'])->middleware('throttle:new-games');
        Route::post('games/{game}/accept', [GameController::class, 'accept']);
        Route::post('games/{game}/decline', [GameController::class, 'decline']);
        Route::post('games/{game}/resign', [GameController::class, 'resign']);
        Route::post('games/{game}/nudge', [GameController::class, 'nudge']);
        Route::post('games/{game}/moves', [GameMoveController::class, 'store']);
        Route::post('games/{game}/cribbage', [CribbageController::class, 'store']);
        Route::get('games/{game}/cribbage/advice', [CribbageController::class, 'advice'])->middleware('throttle:advice');
        Route::get('games/{game}/cribbage/hint', [CribbageController::class, 'hint'])->middleware('throttle:hint');
        Route::get('games/{game}/messages', [GameMessageController::class, 'index'])->middleware('cache.headers:private;no_cache;etag');
        Route::post('games/{game}/messages', [GameMessageController::class, 'store'])->middleware('throttle:chat');
    });
});
