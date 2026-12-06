<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cpay_account_wallets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('provider_id')->constrained()->cascadeOnDelete();
            $table->foreignId('provider_currency_route_id')->constrained()->cascadeOnDelete();
            $table->foreignId('currency_id')->constrained()->cascadeOnDelete();
            $table->string('cpay_currency_id', 64);
            $table->string('cpay_currency_name', 64)->nullable();
            $table->string('cpay_currency_title', 128)->nullable();
            $table->string('cpay_node_type', 64)->nullable();
            $table->string('wallet_id', 128);
            $table->string('address', 255);
            $table->text('passphrase');
            $table->decimal('balance', 24, 8)->default(0);
            $table->decimal('balance_usd', 24, 8)->default(0);
            $table->boolean('is_default')->default(false);
            $table->timestamp('last_synced_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->unique('provider_currency_route_id', 'cpay_account_wallets_route_unique');
            $table->index(['provider_id', 'currency_id'], 'cpay_account_wallets_provider_currency_idx');
            $table->unique('wallet_id', 'cpay_account_wallets_wallet_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cpay_account_wallets');
    }
};
