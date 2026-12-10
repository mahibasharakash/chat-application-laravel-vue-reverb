<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\GroupController;
use Illuminate\Support\Facades\Route;

Route::post('/auth/register', [AuthController::class, 'register'])->middleware('guest');
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('guest');
Route::post('/auth/logout', [AuthController::class, 'logout'])->middleware('auth');

Route::middleware('auth')->prefix('api')->group(function () {
    // One-to-one chat
    Route::get('/contacts', [ChatController::class, 'contacts']);
    Route::get('/messages/{user}', [ChatController::class, 'messages']);
    Route::post('/messages/{user}', [ChatController::class, 'send']);
    Route::post('/messages/{user}/read', [ChatController::class, 'markRead']);

    // Group chat
    Route::get('/groups', [GroupController::class, 'index']);
    Route::post('/groups', [GroupController::class, 'store']);
    Route::get('/groups/{group}/messages', [GroupController::class, 'messages']);
    Route::post('/groups/{group}/messages', [GroupController::class, 'send']);
    Route::post('/groups/{group}/read', [GroupController::class, 'read']);
});

// The Vue app is served for every other URL.
Route::view('/{any?}', 'app')->where('any', '^(?!api|auth|broadcasting|build|up).*$');
