<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('game_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('game_id')->constrained('games')->cascadeOnDelete();
            $table->foreignId('currency_id')->constrained('currencies')->cascadeOnDelete();
            $table->string('session_type', 20);
            $table->string('redirect_url', 2048);
            $table->timestamps();

            $table->index(['user_id', 'session_type']);
            $table->index(['game_id', 'currency_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_sessions');
    }
};
