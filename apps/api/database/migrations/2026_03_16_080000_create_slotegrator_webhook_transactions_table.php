<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'slotegrator';

    public function up(): void
    {
        Schema::create('slotegrator_transactions', function (Blueprint $table): void {
            $table->id();
            $table->string('action', 32)->index();
            $table->string('provider_transaction_id', 191)->nullable()->unique();
            $table->string('bet_transaction_id', 191)->nullable()->index();
            $table->string('player_id', 191)->index();
            $table->string('currency_code', 16)->index();
            $table->string('game_uuid', 191)->nullable();
            $table->string('session_id', 191)->nullable()->index();
            $table->string('round_id', 191)->nullable()->index();
            $table->string('provider_round_id', 191)->nullable()->index();
            $table->string('transaction_type', 64)->nullable();
            $table->string('raw_amount', 64)->nullable();
            $table->bigInteger('amount_minor')->nullable();
            $table->unsignedBigInteger('wallet_transaction_id')->nullable()->index();
            $table->unsignedBigInteger('ledger_entry_id')->nullable()->index();
            $table->string('integrator_transaction_id', 191)->nullable();
            $table->string('status', 32)->index();
            $table->string('error_code', 64)->nullable()->index();
            $table->text('error_description')->nullable();
            $table->json('request_payload')->nullable();
            $table->json('response_payload')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['action', 'bet_transaction_id']);
            $table->index(['action', 'status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('slotegrator_transactions');
    }
};
