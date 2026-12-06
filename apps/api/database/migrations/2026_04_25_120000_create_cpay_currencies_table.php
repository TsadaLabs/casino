<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cpay_currencies', function (Blueprint $table): void {
            $table->id();
            $table->string('cpay_currency_id', 64);
            $table->string('name', 64)->nullable();
            $table->string('title', 255)->nullable();
            $table->string('node_type', 64)->nullable();
            $table->string('currency_type', 64)->nullable();
            $table->string('main_currency_id', 64)->nullable();
            $table->decimal('replenish_minimum_value', 24, 8)->nullable();
            $table->unsignedInteger('decimals')->nullable();
            $table->boolean('support_swap')->default(false);
            $table->boolean('support_multisend')->default(false);
            $table->boolean('support_recurring_payment')->default(false);
            $table->boolean('is_in_checkout')->default(false);
            $table->json('contract_address')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->unique('cpay_currency_id');
            $table->index('name');
            $table->index('node_type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cpay_currencies');
    }
};
