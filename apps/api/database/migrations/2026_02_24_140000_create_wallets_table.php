<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('currency_id')->constrained()->restrictOnDelete();
            $table->bigInteger('real_balance_minor')->default(0);
            $table->bigInteger('bonus_balance_minor')->default(0);
            $table->timestamps();

            $table->unique(['user_id', 'currency_id']);
            $table->index('currency_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallets');
    }
};
