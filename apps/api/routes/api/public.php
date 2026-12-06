<?php

use App\Http\Controllers\Api\Public\PublicAuthConfigController;
use App\Http\Controllers\Api\Public\PublicBannerController;
use App\Http\Controllers\Api\Public\PublicBonusController;
use App\Http\Controllers\Api\Public\PublicBootstrapController;
use App\Http\Controllers\Api\Public\PublicCategoryController;
use App\Http\Controllers\Api\Public\PublicCountryAccessController;
use App\Http\Controllers\Api\Public\PublicCountryController;
use App\Http\Controllers\Api\Public\PublicFooterController;
use App\Http\Controllers\Api\Public\PublicGameController;
use App\Http\Controllers\Api\Public\PublicGamesController;
use App\Http\Controllers\Api\Public\PublicHomeController;
use App\Http\Controllers\Api\Public\PublicLanguageController;
use App\Http\Controllers\Api\Public\PublicPublisherController;
use App\Http\Controllers\Api\Public\PublicSessionController;
use Illuminate\Support\Facades\Route;

Route::get('/home', [PublicHomeController::class, 'home']);
Route::get('/auth/config', [PublicAuthConfigController::class, 'show']);
Route::get('/bootstrap', [PublicBootstrapController::class, 'show']);
Route::get('/footer', [PublicFooterController::class, 'index']);
Route::get('/banners', [PublicBannerController::class, 'index']);
Route::get('/country-access', [PublicCountryAccessController::class, 'check']);
Route::get('/countries/supported', [PublicCountryController::class, 'supported']);
Route::get('/countries', [PublicCountryController::class, 'index']);
Route::get('/languages', [PublicLanguageController::class, 'index']);
Route::get('/games', [PublicGamesController::class, 'index']);
Route::get('/games/{slug}', [PublicGameController::class, 'show']);
Route::get('/categories', [PublicCategoryController::class, 'index']);
Route::get('/categories/{slug}/games', [PublicCategoryController::class, 'games']);
Route::get('/categories/{slug}', [PublicCategoryController::class, 'show']);
Route::get('/publishers', [PublicPublisherController::class, 'index']);
Route::get('/publishers/{slug}/games', [PublicPublisherController::class, 'games']);
Route::get('/publishers/{slug}', [PublicPublisherController::class, 'show']);
Route::get('/bonuses', [PublicBonusController::class, 'index']);
Route::post('/sessions', [PublicSessionController::class, 'create']);
