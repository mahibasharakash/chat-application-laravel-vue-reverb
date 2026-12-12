<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\FriendController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::post('/auth/register', [AuthController::class, 'register'])->middleware('guest');
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('guest');
Route::post('/auth/logout', [AuthController::class, 'logout'])->middleware('auth');

Route::middleware('auth')->prefix('api')->group(function () {
    // Profile
    Route::post('/profile', [ProfileController::class, 'update']);
    Route::get('/users/{user}/avatar', [ProfileController::class, 'avatar']);
    Route::get('/users/{user}/profile', [ProfileController::class, 'show']);

    // Friends
    Route::get('/people', [FriendController::class, 'people']);
    Route::post('/friends/{user}/request', [FriendController::class, 'request']);
    Route::post('/friends/{user}/accept', [FriendController::class, 'accept']);
    Route::delete('/friends/{user}', [FriendController::class, 'destroy']);

    // One-to-one chat (friends only)
    Route::get('/contacts', [ChatController::class, 'contacts']);
    Route::get('/messages/{user}', [ChatController::class, 'messages']);
    Route::post('/messages/{user}', [ChatController::class, 'send']);
    Route::post('/messages/{user}/read', [ChatController::class, 'markRead']);
    Route::get('/messages/{message}/file', [ChatController::class, 'file']);
    Route::patch('/messages/{message}', [ChatController::class, 'updateMessage']);
    Route::delete('/messages/{message}', [ChatController::class, 'destroyMessage']);

    // Group chat
    Route::get('/groups', [GroupController::class, 'index']);
    Route::post('/groups', [GroupController::class, 'store']);
    Route::get('/groups/{group}/messages', [GroupController::class, 'messages']);
    Route::post('/groups/{group}/messages', [GroupController::class, 'send']);
    Route::post('/groups/{group}/read', [GroupController::class, 'read']);
    Route::get('/group-messages/{groupMessage}/file', [GroupController::class, 'file']);
    Route::patch('/group-messages/{groupMessage}', [GroupController::class, 'updateMessage']);
    Route::delete('/group-messages/{groupMessage}', [GroupController::class, 'destroyMessage']);
    Route::delete('/groups/{group}', [GroupController::class, 'destroy']);
});

// The Vue app is served for every other URL.
Route::view('/{any?}', 'app')->where('any', '^(?!api|auth|broadcasting|build|up).*$');
