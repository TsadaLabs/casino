<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->constrained()->restrictOnDelete();
            $table->foreignId('wallet_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('currency_id')->constrained()->restrictOnDelete();
            $table->foreignId('wallet_address_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('provider_currency_route_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 32);
            $table->string('status', 32)->default('pending');
            $table->bigInteger('amount_minor');
            $table->string('provider_payment_id')->nullable();
            $table->string('provider_transaction_id')->nullable();
            $table->string('idempotency_key', 128);
            $table->string('requested_network_code', 64)->nullable();
            $table->string('tx_hash')->nullable();
            $table->string('from_address')->nullable();
            $table->string('to_address')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->json('request_payload')->nullable();
            $table->json('response_payload')->nullable();
            $table->json('callback_payload')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->unique(['provider_id', 'type', 'idempotency_key'], 'payments_provider_type_idempotency_unique');
            $table->index(['user_id', 'status']);
            $table->index(['wallet_id', 'status']);
            $table->index(['provider_id', 'status']);
            $table->index('provider_payment_id');
            $table->index('provider_transaction_id');
            $table->index('tx_hash');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
