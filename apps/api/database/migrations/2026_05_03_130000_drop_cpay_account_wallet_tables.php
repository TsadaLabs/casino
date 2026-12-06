<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('cpay_account_wallet_tokens');
        Schema::dropIfExists('cpay_account_wallets');
    }

    public function down(): void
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

        Schema::table('cpay_account_wallets', function (Blueprint $table): void {
            $table->text('private_key')->nullable()->after('address');
        });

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
};
