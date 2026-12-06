<?php

use App\Http\Controllers\Api\Internal\FrontendTrackingBootstrapController;
use Illuminate\Support\Facades\Route;

Route::middleware('internal-tracking')->group(function (): void {
    Route::post('frontend-tracking/bootstrap', [FrontendTrackingBootstrapController::class, 'store']);
});
