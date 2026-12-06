<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wallet_id')->constrained()->cascadeOnDelete();
            $table->foreignId('provider_id')->constrained()->restrictOnDelete();
            $table->foreignId('provider_currency_route_id')->constrained()->restrictOnDelete();
            $table->string('address');
            $table->string('tag')->nullable();
            $table->string('memo')->nullable();
            $table->string('reference')->nullable();
            $table->string('status', 32)->default('active');
            $table->boolean('is_default')->default(false);
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['wallet_id', 'status']);
            $table->index(['provider_id', 'status']);
            $table->index(['provider_currency_route_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_addresses');
    }
};
