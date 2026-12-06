<?php

use App\Http\Controllers\Api\Hooks\CpayWebhookController;
use App\Http\Controllers\Api\Hooks\SlotegratorWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('cpay', [CpayWebhookController::class, 'handle']);
Route::post('slotegrator', [SlotegratorWebhookController::class, 'handle']);
