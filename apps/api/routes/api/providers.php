<?php

use App\Http\Controllers\Api\Admin\CpayCurrencyController;
use App\Http\Controllers\Api\Admin\GamingDbxController;
use App\Http\Controllers\Api\Admin\SlotegratorController;
use Illuminate\Support\Facades\Route;

Route::prefix('slotegrator')->group(function (): void {
    Route::get('games', [SlotegratorController::class, 'games']);
    Route::post('sync-runs', [SlotegratorController::class, 'startSync']);
    Route::get('sync-runs', [SlotegratorController::class, 'syncRuns']);
    Route::get('sync-runs/{run}', [SlotegratorController::class, 'showSyncRun']);
    Route::post('sync-runs/{run}/cancel', [SlotegratorController::class, 'cancelSyncRun']);
    Route::post('catalog-link-runs', [SlotegratorController::class, 'startCatalogLinkRun']);
    Route::get('catalog-link-runs', [SlotegratorController::class, 'catalogLinkRuns']);
    Route::get('catalog-link-runs/{run}', [SlotegratorController::class, 'showCatalogLinkRun']);
    Route::post('catalog-link-runs/{run}/cancel', [SlotegratorController::class, 'cancelCatalogLinkRun']);
    Route::get('tags', [SlotegratorController::class, 'tags']);
    Route::post('tags/sync-runs', [SlotegratorController::class, 'startTagsSync']);
    Route::get('tags/sync-runs', [SlotegratorController::class, 'tagsSyncRuns']);
    Route::get('tags/sync-runs/{run}', [SlotegratorController::class, 'showTagsSyncRun']);
    Route::post('tags/sync-runs/{run}/cancel', [SlotegratorController::class, 'cancelTagsSyncRun']);
    Route::get('limits', [SlotegratorController::class, 'limits']);
    Route::get('jackpots', [SlotegratorController::class, 'jackpots']);
    Route::get('free-spins', [SlotegratorController::class, 'freeSpins']);
    Route::get('free-vouchers', [SlotegratorController::class, 'freeVouchers']);
    Route::get('validation', [SlotegratorController::class, 'validation']);
    Route::post('validation', [SlotegratorController::class, 'startValidation']);
});

Route::prefix('cpay')->group(function (): void {
    Route::get('currencies', [CpayCurrencyController::class, 'index']);
    Route::post('currencies/refresh', [CpayCurrencyController::class, 'refresh']);
});

Route::prefix('gamingdbx')->group(function (): void {
    Route::post('test', [GamingDbxController::class, 'testConnection']);
    Route::get('studios', [GamingDbxController::class, 'studios']);
    Route::get('games', [GamingDbxController::class, 'games']);
    Route::post('sync-runs', [GamingDbxController::class, 'startSync']);
    Route::get('sync-runs', [GamingDbxController::class, 'syncRuns']);
    Route::get('sync-runs/{run}', [GamingDbxController::class, 'showSyncRun']);
    Route::post('sync-runs/{run}/cancel', [GamingDbxController::class, 'cancelSyncRun']);
});
