<?php

use App\Http\Controllers\Api\Player\PlayerAuthController;
use App\Http\Controllers\Api\Player\PlayerBetController;
use App\Http\Controllers\Api\Player\PlayerBonusController;
use App\Http\Controllers\Api\Player\PlayerCurrencyController;
use App\Http\Controllers\Api\Player\PlayerDepositRequestController;
use App\Http\Controllers\Api\Player\PlayerLedgerController;
use App\Http\Controllers\Api\Player\PlayerOAuthController;
use App\Http\Controllers\Api\Player\PlayerPasswordlessAuthController;
use App\Http\Controllers\Api\Player\PlayerPaymentController;
use App\Http\Controllers\Api\Player\PlayerPaymentOptionController;
use App\Http\Controllers\Api\Player\PlayerRankController;
use App\Http\Controllers\Api\Player\PlayerSessionController;
use App\Http\Controllers\Api\Player\PlayerTransactionController;
use App\Http\Controllers\Api\Player\PlayerWalletAddressController;
use App\Http\Controllers\Api\Player\PlayerWalletController;
use App\Http\Controllers\Api\Player\PlayerWithdrawalRequestController;
use Illuminate\Support\Facades\Route;

Route::middleware('geo-block')->group(function (): void {
    Route::post('auth/start', [PlayerPasswordlessAuthController::class, 'start'])->middleware('throttle:10,1');
    Route::post('auth/verify', [PlayerPasswordlessAuthController::class, 'verify'])->middleware('throttle:20,1');
    Route::post('auth/resend', [PlayerPasswordlessAuthController::class, 'resend'])->middleware('throttle:10,1');
    Route::get('oauth/{provider}/redirect', [PlayerOAuthController::class, 'redirect']);
    Route::get('oauth/{provider}/callback', [PlayerOAuthController::class, 'callback']);
    Route::post('oauth/exchange', [PlayerOAuthController::class, 'exchange']);

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('me', [PlayerAuthController::class, 'me']);
        Route::post('email-verification/request', [PlayerAuthController::class, 'requestEmailVerificationOtp']);
        Route::post('email-verification/verify', [PlayerAuthController::class, 'verifyAuthenticatedEmailOtp']);
        Route::post('sessions', [PlayerSessionController::class, 'create']);
        Route::get('currencies', [PlayerCurrencyController::class, 'index']);
        Route::get('wallets', [PlayerWalletController::class, 'index']);
        Route::put('wallets/{wallet}/select', [PlayerWalletController::class, 'select']);
        Route::get('wallets/{wallet}/payment-options', [PlayerPaymentOptionController::class, 'index']);
        Route::post('wallets/{wallet}/deposit-address', [PlayerWalletAddressController::class, 'ensureDepositAddress']);
        Route::get('wallets/{wallet}/balance', [PlayerLedgerController::class, 'balance']);
        Route::get('wallets/{wallet}/statement', [PlayerLedgerController::class, 'statement']);
        Route::get('payments', [PlayerPaymentController::class, 'index']);
        Route::get('transactions', [PlayerTransactionController::class, 'index']);
        Route::post('deposit-requests', [PlayerDepositRequestController::class, 'create']);
        Route::get('deposit-requests', [PlayerDepositRequestController::class, 'index']);
        Route::get('deposit-requests/{depositRequest}', [PlayerDepositRequestController::class, 'show']);
        Route::post('withdrawal-requests', [PlayerWithdrawalRequestController::class, 'create']);
        Route::get('withdrawal-requests', [PlayerWithdrawalRequestController::class, 'index']);
        Route::get('withdrawal-requests/{withdrawalRequest}', [PlayerWithdrawalRequestController::class, 'show']);
        Route::get('bets', [PlayerBetController::class, 'index']);
        Route::get('bets/{bet}', [PlayerBetController::class, 'show']);
        Route::get('ranks/me', [PlayerRankController::class, 'show']);
        Route::get('bonuses', [PlayerBonusController::class, 'index']);
        Route::post('bonuses/{userBonus}/cancel', [PlayerBonusController::class, 'cancel']);
    });
});
