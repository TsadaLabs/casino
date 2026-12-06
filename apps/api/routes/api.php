<?php

use Illuminate\Broadcasting\BroadcastController;
use Illuminate\Support\Facades\Route;

Route::post('broadcasting/auth', [BroadcastController::class, 'authenticate'])->middleware('auth:sanctum');

Route::prefix('admin')->group(base_path('routes/api/admin.php'));
Route::prefix('public')->group(base_path('routes/api/public.php'));
Route::prefix('player')->group(base_path('routes/api/player.php'));
Route::prefix('hooks')->group(base_path('routes/api/hooks.php'));
Route::prefix('internal')->group(base_path('routes/api/internal.php'));
