<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cpay_account_wallet_tokens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cpay_account_wallet_id')->constrained()->cascadeOnDelete();
            $table->foreignId('provider_id')->constrained()->cascadeOnDelete();
            $table->string('cpay_currency_id', 64);
            $table->string('cpay_currency_name', 64)->nullable();
            $table->string('cpay_currency_title', 128)->nullable();
            $table->string('cpay_node_type', 64)->nullable();
            $table->decimal('balance', 24, 8)->default(0);
            $table->decimal('hold_balance', 24, 8)->default(0);
            $table->decimal('balance_usd', 24, 8)->nullable();
            $table->decimal('available_balance', 24, 8)->nullable();
            $table->decimal('available_balance_usd', 24, 8)->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->unique(['cpay_account_wallet_id', 'cpay_currency_id'], 'cpay_wallet_tokens_wallet_currency_unique');
            $table->index(['provider_id', 'cpay_currency_id'], 'cpay_wallet_tokens_provider_currency_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cpay_account_wallet_tokens');
    }
};
