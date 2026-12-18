<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CallController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\FriendController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\StoryController;
use Illuminate\Support\Facades\Route;

Route::post('/auth/register', [AuthController::class, 'register'])->middleware('guest');
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('guest');
Route::post('/auth/logout', [AuthController::class, 'logout'])->middleware('auth');

// Forgot / reset password (limited to 6 attempts per minute per visitor)
Route::middleware(['guest', 'throttle:6,1'])->group(function () {
    Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('/auth/reset-password/check', [AuthController::class, 'checkResetToken']);
    Route::post('/auth/reset-password', [AuthController::class, 'resetPassword']);
});

// The link in the reset email opens the Vue app, which shows the "choose a new password" form.
// Laravel's built-in reset email looks this route up by its name.
Route::view('/reset-password/{token}', 'app')->name('password.reset');

Route::middleware('auth')->prefix('api')->group(function () {
    // Profile
    Route::post('/profile', [ProfileController::class, 'update']);
    Route::get('/users/{user}/avatar', [ProfileController::class, 'avatar']);
    Route::get('/users/{user}/profile', [ProfileController::class, 'show']);

    // Video calls (the video itself goes browser-to-browser; these routes only do the signalling)
    Route::get('/calls/active', [CallController::class, 'active']);
    Route::post('/calls', [CallController::class, 'start'])->middleware('throttle:30,1');
    Route::post('/calls/{callId}/join', [CallController::class, 'join']);
    Route::post('/calls/{callId}/decline', [CallController::class, 'decline']);
    Route::post('/calls/{callId}/leave', [CallController::class, 'leave']);
    Route::post('/calls/{callId}/signal', [CallController::class, 'signal'])->middleware('throttle:900,1');

    // Stories (visible to accepted friends for 24 hours)
    Route::get('/stories', [StoryController::class, 'index']);
    Route::post('/stories', [StoryController::class, 'store'])->middleware('throttle:20,1');
    Route::get('/stories/{story}/media', [StoryController::class, 'media']);
    Route::post('/stories/{story}/view', [StoryController::class, 'view']);
    Route::get('/stories/{story}/viewers', [StoryController::class, 'viewers']);
    Route::delete('/stories/{story}', [StoryController::class, 'destroy']);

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
    Route::post('/groups/{group}/members', [GroupController::class, 'addMembers']);
    Route::post('/groups/{group}/leave', [GroupController::class, 'leave']);
    Route::delete('/groups/{group}', [GroupController::class, 'destroy']);
});

// The Vue app is served for every other URL.
Route::view('/{any?}', 'app')->where('any', '^(?!api|auth|broadcasting|build|up).*$');
