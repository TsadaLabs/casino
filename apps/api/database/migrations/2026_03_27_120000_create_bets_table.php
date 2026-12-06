<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bets', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 64)->index();
            $table->string('provider_entity', 64)->default('game_transaction');
            $table->string('aggregation_source', 64);
            $table->string('aggregation_key', 255);
            $table->foreignId('player_id')->constrained('users');
            $table->string('currency_code', 16)->index();
            $table->string('game_uuid', 191)->nullable()->index();
            $table->string('session_id', 191)->nullable()->index();
            $table->string('round_id', 191)->nullable()->index();
            $table->string('provider_round_id', 191)->nullable()->index();
            $table->string('bet_transaction_id', 191)->nullable();
            $table->string('status', 32)->default('open')->index();
            $table->boolean('is_closed')->default(false)->index();
            $table->string('close_reason', 64)->nullable()->index();
            $table->unsignedBigInteger('transaction_count')->default(0);
            $table->unsignedBigInteger('bet_count')->default(0);
            $table->unsignedBigInteger('win_count')->default(0);
            $table->unsignedBigInteger('refund_count')->default(0);
            $table->unsignedBigInteger('rollback_count')->default(0);
            $table->bigInteger('total_bet_minor')->default(0);
            $table->bigInteger('total_win_minor')->default(0);
            $table->bigInteger('total_refund_minor')->default(0);
            $table->bigInteger('total_adjustment_minor')->default(0);
            $table->bigInteger('net_result_minor')->default(0);
            $table->boolean('has_final_flag')->default(false);
            $table->boolean('has_unknown_transaction_types')->default(false);
            $table->timestamp('started_at')->nullable()->index();
            $table->timestamp('last_transaction_at')->nullable()->index();
            $table->timestamp('closed_at')->nullable()->index();
            $table->unsignedBigInteger('first_slotegrator_transaction_id')->nullable()->index();
            $table->unsignedBigInteger('last_slotegrator_transaction_id')->nullable()->index();
            $table->string('first_provider_transaction_ref', 191)->nullable();
            $table->string('last_provider_transaction_ref', 191)->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'aggregation_key']);
            $table->index(['player_id', 'last_transaction_at', 'id'], 'bets_player_last_tx_idx');
            $table->index(['provider', 'status', 'last_transaction_at'], 'bets_provider_status_last_tx_idx');
            $table->index(['provider', 'is_closed', 'last_transaction_at'], 'bets_provider_closed_last_tx_idx');
            $table->index('total_bet_minor');
            $table->index('net_result_minor');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bets');
    }
};
